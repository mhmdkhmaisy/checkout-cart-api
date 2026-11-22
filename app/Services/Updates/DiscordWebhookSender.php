<?php

namespace App\Services\Updates;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Posts, edits and deletes webhook messages on Discord, one call at a time.
 *
 * - Sending uses ?wait=true: Discord only answers once the message exists, so the next
 *   message cannot be created before it (without it Discord answers 204 straight away and
 *   messages sent close together can show up out of order). The created message is returned.
 * - Follows Discord's rate limit headers and waits as long as a 429 asks.
 * - Retries only when the request certainly did not take effect (429, 5xx, connection refused).
 *   A timeout is retried once; other 4xx errors fail at once with Discord's error text.
 */
class DiscordWebhookSender
{
    private const TIMEOUT_SECONDS = 20;
    private const MAX_ATTEMPTS = 4;
    private const MAX_RATE_LIMIT_WAIT = 60.0;

    /** Discord error code for a message that no longer exists. */
    public const UNKNOWN_MESSAGE = 10008;

    /** Earliest time of the next call per webhook (from X-RateLimit-* headers). */
    private array $waitUntil = [];

    /**
     * Sends one message and returns the created message (array with at least 'id').
     *
     * @throws DiscordRequestException
     */
    public function send(string $webhookUrl, array $payload): array
    {
        return $this->request('post', $this->withQuery($webhookUrl, 'wait=true'), $payload, $webhookUrl) ?? [];
    }

    /**
     * Replaces a message's content and embeds. Missing keys are cleared, so an edited
     * message never keeps old text or embeds. Returns the edited message.
     *
     * @throws DiscordRequestException (isMissingMessage() when it was deleted in Discord)
     */
    public function edit(string $webhookUrl, string $messageId, array $payload): array
    {
        $payload += ['content' => '', 'embeds' => []];

        return $this->request('patch', $this->messageUrl($webhookUrl, $messageId), $payload, $webhookUrl) ?? [];
    }

    /**
     * Deletes a message. A message that is already gone counts as deleted.
     *
     * @throws DiscordRequestException
     */
    public function delete(string $webhookUrl, string $messageId): void
    {
        try {
            $this->request('delete', $this->messageUrl($webhookUrl, $messageId), null, $webhookUrl);
        } catch (DiscordRequestException $e) {
            if (!$e->isMissingMessage()) {
                throw $e;
            }
        }
    }

    private function request(string $method, string $url, ?array $payload, string $bucketKey): ?array
    {
        $lastError = 'unknown error';

        for ($attempt = 1; $attempt <= self::MAX_ATTEMPTS; $attempt++) {
            $this->respectBucket($bucketKey);

            try {
                $http = Http::timeout(self::TIMEOUT_SECONDS)->acceptJson();
                $response = $payload === null ? $http->{$method}($url) : $http->{$method}($url, $payload);
            } catch (ConnectionException $e) {
                $lastError = $e->getMessage();
                // A timeout may mean Discord did act on the request: retry only once.
                if (str_contains(strtolower($lastError), 'timed out') && $attempt >= 2) {
                    break;
                }
                $this->sleep(min(2 ** $attempt, 8));
                continue;
            }

            $this->rememberBucket($bucketKey, $response);

            if ($response->successful()) {
                return $response->status() === 204 ? null : ($response->json() ?? []);
            }

            if ($response->status() === 429) {
                $retryAfter = (float) ($response->json('retry_after') ?? $response->header('Retry-After') ?: 1);
                $lastError = 'rate limited';
                $this->sleep(min(max($retryAfter, 0.5), self::MAX_RATE_LIMIT_WAIT));
                continue;
            }

            if ($response->serverError()) {
                $lastError = 'Discord error ' . $response->status();
                $this->sleep(min(2 ** $attempt, 8));
                continue;
            }

            // 4xx: the payload, message or webhook is wrong; retrying will not help.
            $code = (int) ($response->json('code') ?? 0);
            $message = $this->describeError($response);
            if ($code !== self::UNKNOWN_MESSAGE) {
                Log::warning('Discord webhook request rejected', ['method' => $method, 'status' => $response->status(), 'error' => $message]);
            }
            throw new DiscordRequestException($message, $response->status(), $code);
        }

        throw new DiscordRequestException("Discord did not accept the request ({$lastError})", 0, 0);
    }

    /** {webhook}/messages/{id}, keeping any query string (e.g. thread_id) at the end. */
    private function messageUrl(string $webhookUrl, string $messageId): string
    {
        [$base, $query] = array_pad(explode('?', $webhookUrl, 2), 2, null);
        return rtrim($base, '/') . '/messages/' . rawurlencode($messageId) . ($query ? '?' . $query : '');
    }

    private function withQuery(string $url, string $query): string
    {
        return $url . (str_contains($url, '?') ? '&' : '?') . $query;
    }

    private function respectBucket(string $key): void
    {
        $until = $this->waitUntil[$key] ?? 0;
        $now = microtime(true);
        if ($until > $now) {
            $this->sleep($until - $now);
        }
    }

    private function rememberBucket(string $key, Response $response): void
    {
        $remaining = $response->header('X-RateLimit-Remaining');
        $resetAfter = $response->header('X-RateLimit-Reset-After');
        if ($remaining !== '' && $remaining !== null && (int) $remaining <= 0 && is_numeric($resetAfter)) {
            $this->waitUntil[$key] = microtime(true) + min((float) $resetAfter, self::MAX_RATE_LIMIT_WAIT);
        }
    }

    private function describeError(Response $response): string
    {
        $json = $response->json();
        if (!is_array($json)) {
            return 'Discord rejected the request (HTTP ' . $response->status() . ')';
        }
        $text = $json['message'] ?? 'Discord rejected the request';
        if (!empty($json['errors'])) {
            $text .= ': ' . mb_substr(json_encode($json['errors'], JSON_UNESCAPED_SLASHES), 0, 300);
        }
        return $text . ' (HTTP ' . $response->status() . ')';
    }

    protected function sleep(float $seconds): void
    {
        if ($seconds > 0) {
            usleep((int) round($seconds * 1_000_000));
        }
    }
}
