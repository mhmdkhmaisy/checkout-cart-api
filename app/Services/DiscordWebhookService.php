<?php

namespace App\Services;

use App\Models\Webhook;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Cache;

class DiscordWebhookService
{
    protected $timeout = 10;
    protected $retries = 2;

    public function getActiveWebhooks(string $eventType)
    {
        return Cache::remember("webhooks.{$eventType}", 300, function() use ($eventType) {
            return Webhook::active()->forEvent($eventType)->get();
        });
    }

    public function sendNotification(string $eventType, array $payload)
    {
        $webhooks = $this->getActiveWebhooks($eventType);

        if ($webhooks->isEmpty()) {
            return;
        }

        foreach ($webhooks as $webhook) {
            $this->sendToWebhook($webhook, $payload);
        }
    }

    protected function sendToWebhook(Webhook $webhook, array $payload)
    {
        $attempt = 0;
        $success = false;

        while ($attempt < $this->retries && !$success) {
            $attempt++;

            try {
                $response = Http::timeout($this->timeout)
                    ->post($webhook->url, $payload);

                if ($response->successful()) {
                    $success = true;
                    Log::info("Discord webhook sent successfully", [
                        'webhook_id' => $webhook->id,
                        'webhook_name' => $webhook->name,
                        'event' => $webhook->event_type,
                    ]);
                } else {
                    Log::warning("Discord webhook failed", [
                        'webhook_id' => $webhook->id,
                        'status' => $response->status(),
                        'attempt' => $attempt,
                    ]);
                }
            } catch (\Exception $e) {
                Log::error("Discord webhook exception", [
                    'webhook_id' => $webhook->id,
                    'error' => $e->getMessage(),
                    'attempt' => $attempt,
                ]);
            }

            if (!$success && $attempt < $this->retries) {
                usleep(500000);
            }
        }

        return $success;
    }

    public function clearCache()
    {
        Cache::forget('webhooks.update.published');
    }
}
