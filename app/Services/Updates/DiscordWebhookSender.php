<?php

namespace App\Services\Updates;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use RuntimeException;

/**
 * Posts messages to a Discord webhook strictly in order.
 *
 * - Every call uses ?wait=true: Discord only answers once the message exists, so the next
 *   message cannot be created before it (without it Discord answers 204 straight away and
 *   messages sent close together can show up out of order).
 * - Follows Discord's rate limit headers and waits as long as a 429 asks.
 * - Retries only when the message was certainly not created (429, 5xx, connection refused).
 *   A timeout is retried once with a longer wait; other 4xx errors fail at once with
 *   Discord's error text.
 */
class DiscordWebhookSender
{
    private const TIMEOUT_SECONDS = 20;
    private const MAX_ATTEMPTS = 4;
    private const MAX_RATE_LIMIT_WAIT = 60.0;

    /** Seconds to wait before the next call on each webhook (from X-RateLimit-* headers). */
    private array $waitUntil = [];

    /**
     * Sends one message and returns the created message (array with at least 'id').
     *
     * @throws RuntimeException when the message could not be sent
     */
    public function send(string $webhookUrl, array $payload): array
    {
        $url = $webhookUrl . (str_contains($webhookUrl, '?') ? '&' : '?') . 'wait=true';
        $lastError = 'unknown error';

        for ($attempt = 1; $attempt <= self::MAX_ATTEMPTS; $attempt++) {
            $this->respectBucket($webhookUrl);

            try {
                $response = Http::timeout(self::TIMEOUT_SECONDS)->acceptJson()->post($url, $payload);
            } catch (ConnectionException $e) {
                $lastError = $e->getMessage();
                $timedOut = str_contains(strtolower($lastError), 'timed out');
                // A timeout may mean Discord did create the message: retry only once.
                if ($timedOut && $attempt >= 2) {
                    break;
                }
                $this->sleep(min(2 ** $attempt, 8));
                continue;
            }

            $this->rememberBucket($webhookUrl, $response);

            if ($response->successful()) {
                return $response->json() ?? [];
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

            // 4xx: the payload or webhook is wrong; retrying will not help.
            $message = $this->describeError($response);
            Log::warning('Discord webhook rejected a message', ['status' => $response->status(), 'error' => $message]);
            throw new RuntimeException($message);
        }

        throw new RuntimeException("Discord did not accept the message ({$lastError})");
    }

    private function respectBucket(string $webhookUrl): void
    {
        $until = $this->waitUntil[$webhookUrl] ?? 0;
        $now = microtime(true);
        if ($until > $now) {
            $this->sleep($until - $now);
        }
    }

    private function rememberBucket(string $webhookUrl, Response $response): void
    {
        $remaining = $response->header('X-RateLimit-Remaining');
        $resetAfter = $response->header('X-RateLimit-Reset-After');
        if ($remaining !== '' && $remaining !== null && (int) $remaining <= 0 && is_numeric($resetAfter)) {
            $this->waitUntil[$webhookUrl] = microtime(true) + min((float) $resetAfter, self::MAX_RATE_LIMIT_WAIT);
        }
    }

    private function describeError(Response $response): string
    {
        $json = $response->json();
        if (!is_array($json)) {
            return 'Discord rejected the message (HTTP ' . $response->status() . ')';
        }
        $text = $json['message'] ?? 'Discord rejected the message';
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
