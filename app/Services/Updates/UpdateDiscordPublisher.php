<?php

namespace App\Services\Updates;

use App\Models\Update;
use App\Models\UpdateDiscordPost;
use App\Models\Webhook;

/**
 * Posts an update to one live webhook and remembers the Discord message ids, so a later
 * send can edit or replace the earlier post instead of adding a second copy.
 *
 * Modes:
 *  - new:    post a new copy (any earlier post stays in Discord and is forgotten).
 *  - edit:   edit the earlier messages in place and delete the ones no longer needed.
 *            Falls back to repost when the new version needs more messages than the old one
 *            (extra messages would land at the bottom of the channel) or a message was deleted.
 *  - repost: delete the earlier messages, then post fresh ones at the bottom of the channel.
 * Without an earlier post, edit and repost simply post.
 */
class UpdateDiscordPublisher
{
    public const MODES = ['new', 'edit', 'repost'];

    public function __construct(private DiscordWebhookSender $sender)
    {
    }

    /**
     * @param array $messages payloads from DiscordUpdateFormatter
     * @return array{action: string, messages: int, notes: string[]} action: sent | edited | reposted
     * @throws DiscordRequestException when Discord refuses (any messages already posted are still recorded)
     */
    public function publish(Update $update, Webhook $webhook, array $messages, string $mode): array
    {
        $post = UpdateDiscordPost::where('update_id', $update->id)->where('webhook_id', $webhook->id)->first();
        $oldIds = $post ? array_values($post->message_ids ?? []) : [];
        $notes = [];

        if ($mode === 'new' || !$oldIds) {
            $ids = $this->postAll($update, $webhook, $messages, $post);
            if ($mode !== 'new' && !$oldIds) {
                $notes[] = 'no earlier post was recorded, so it was posted';
            }
            $this->record($update, $webhook, $post, $ids, 'sent');
            return ['action' => 'sent', 'messages' => count($ids), 'notes' => $notes];
        }

        if ($mode === 'edit') {
            if (count($messages) > count($oldIds)) {
                $notes[] = 'the new version needs ' . count($messages) . ' messages and the old post had ' . count($oldIds) . ', so it was re-posted';
            } else {
                try {
                    foreach ($messages as $i => $payload) {
                        $this->sender->edit($webhook->url, $oldIds[$i], $payload);
                    }
                    $removed = 0;
                    foreach (array_slice($oldIds, count($messages)) as $id) {
                        $this->sender->delete($webhook->url, $id);
                        $removed++;
                    }
                    $kept = array_slice($oldIds, 0, count($messages));
                    if ($removed) {
                        $notes[] = "{$removed} message(s) no longer needed were deleted";
                    }
                    $this->record($update, $webhook, $post, $kept, 'edited');
                    return ['action' => 'edited', 'messages' => count($kept), 'notes' => $notes];
                } catch (DiscordRequestException $e) {
                    if (!$e->isMissingMessage()) {
                        throw $e;
                    }
                    $notes[] = 'a message of the old post was deleted in Discord, so it was re-posted';
                }
            }
        }

        // repost (or edit fallback): remove the old messages first, then post fresh ones.
        foreach ($oldIds as $id) {
            try {
                $this->sender->delete($webhook->url, $id);
            } catch (DiscordRequestException $e) {
                $notes[] = 'the old post could not be deleted (' . $e->getMessage() . ')';
                break;
            }
        }
        $ids = $this->postAll($update, $webhook, $messages, $post);
        $this->record($update, $webhook, $post, $ids, 'reposted');

        return ['action' => 'reposted', 'messages' => count($ids), 'notes' => $notes];
    }

    /** Posts every message in order; on failure records what was posted, then rethrows. */
    private function postAll(Update $update, Webhook $webhook, array $messages, ?UpdateDiscordPost $post): array
    {
        $ids = [];
        try {
            foreach ($messages as $payload) {
                $created = $this->sender->send($webhook->url, $payload);
                if (!empty($created['id'])) {
                    $ids[] = (string) $created['id'];
                }
            }
        } catch (DiscordRequestException $e) {
            if ($ids) {
                // Keep the partial post so a later re-send can clean it up.
                $this->record($update, $webhook, $post, $ids, 'sent');
            }
            throw new DiscordRequestException(
                'failed after ' . count($ids) . ' of ' . count($messages) . ' message(s): ' . $e->getMessage(),
                $e->status,
                $e->discordCode
            );
        }

        return $ids;
    }

    private function record(Update $update, Webhook $webhook, ?UpdateDiscordPost $post, array $ids, string $action): void
    {
        $now = now();
        UpdateDiscordPost::updateOrCreate(
            ['update_id' => $update->id, 'webhook_id' => $webhook->id],
            [
                'message_ids' => array_values($ids),
                'last_action' => $action,
                'first_sent_at' => $post?->first_sent_at ?? $now,
                'last_sent_at' => $now,
            ]
        );
    }
}
