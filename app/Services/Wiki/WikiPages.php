<?php

namespace App\Services\Wiki;

use App\Models\User;
use App\Models\WikiPage;
use App\Models\WikiPageRevision;
use App\Models\WikiSlug;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Saves wiki pages. Every save writes a revision; a slug change keeps the old slug as a redirect; saving on top of
 * someone else's newer revision is refused (WikiEditConflict) so nobody silently overwrites another edit.
 */
class WikiPages
{
    /**
     * @param array{title: string, slug?: ?string, type?: string, subject_id?: ?int, title_from_data?: bool,
     *              summary?: ?string, content: string, category_id?: ?int, status: string, note?: ?string} $data
     * @param int|null $baseRevisionId the revision the editor started from (null for a new page)
     */
    public function save(?WikiPage $page, array $data, ?User $user, ?int $baseRevisionId = null): WikiPage
    {
        return DB::transaction(function () use ($page, $data, $user, $baseRevisionId) {
            if ($page) {
                // Lock the page row so two saves can't both pass the conflict check.
                $page = WikiPage::whereKey($page->id)->lockForUpdate()->firstOrFail();
                $latest = $page->revisions()->value('id');
                if ($latest !== null && $baseRevisionId !== null && $latest !== $baseRevisionId) {
                    $by = WikiPageRevision::with('user')->find($latest)?->user?->username ?? 'someone';
                    throw new WikiEditConflict("{$by} saved this page after you opened it.");
                }
            } else {
                $page = new WikiPage([
                    'type' => $data['type'] ?? 'article',
                    'subject_id' => $data['subject_id'] ?? null,
                    'created_by' => $user?->id,
                ]);
            }

            $oldSlug = $page->exists ? $page->slug : null;
            // Keep the requested slug when it is free (or already this page's); otherwise make a free one.
            $requested = \Illuminate\Support\Str::limit(\Illuminate\Support\Str::slug((string) ($data['slug'] ?? '')), 140, '');
            if ($requested !== '' && ($requested === $oldSlug
                    || (!WikiPage::slugTaken($requested, $page->id) && !in_array($requested, WikiPage::RESERVED_SLUGS, true)))) {
                $slug = $requested;
            } elseif ($requested === '' && $oldSlug) {
                $slug = $oldSlug;
            } else {
                $slug = WikiPage::uniqueSlug($requested !== '' ? $requested : $data['title'], $page->id);
            }

            $page->fill([
                'title' => $data['title'],
                'slug' => $slug,
                'title_from_data' => (bool) ($data['title_from_data'] ?? false),
                'summary' => $data['summary'] ?? null,
                'content' => $data['content'],
                'category_id' => $data['category_id'] ?? null,
                'status' => $data['status'],
                'updated_by' => $user?->id,
            ]);
            if ($page->status === 'published' && !$page->published_at) {
                $page->published_at = now();
            }
            $page->save();

            if ($oldSlug && $oldSlug !== $page->slug) {
                WikiSlug::firstOrCreate(['slug' => $oldSlug], ['page_id' => $page->id]);
            }
            // The page took back one of its own old slugs: that slug is no longer a redirect.
            WikiSlug::where('slug', $page->slug)->where('page_id', $page->id)->delete();

            WikiPageRevision::create([
                'page_id' => $page->id,
                'title' => $page->title,
                'summary' => $page->summary,
                'content' => $page->content,
                'category_id' => $page->category_id,
                'status' => $page->status,
                'user_id' => $user?->id,
                'note' => $data['note'] ?? null,
            ]);

            return $page;
        });
    }

    /** Saves the page again with an older revision's text (a new revision; history is never rewritten). */
    public function restore(WikiPage $page, WikiPageRevision $revision, User $user): WikiPage
    {
        if ($revision->page_id !== $page->id) {
            throw new RuntimeException('That revision belongs to another page.');
        }

        return $this->save($page, [
            'title' => $revision->title,
            'slug' => $page->slug,
            'title_from_data' => $page->title_from_data,
            'summary' => $revision->summary,
            'content' => $revision->content,
            'category_id' => $revision->category_id,
            'status' => $revision->status,
            'note' => "Restored revision #{$revision->id}",
        ], $user);
    }
}
