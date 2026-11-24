<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * The game server's last Account Storage sync, one row per world (see the migration). Written by every
 * POST /api/storage/sync, read by the admin page for the countdown, the "not syncing" warning and online tags.
 */
class AccountStorageSyncStatus extends Model
{
    protected $table = 'account_storage_sync_status';

    protected $guarded = [];

    protected $casts = [
        'last_sync_at' => 'datetime',
        'next_sync' => 'integer',
        'online_count' => 'integer',
        'online_keys' => 'array',
        'last_sent' => 'integer',
        'last_delivered' => 'integer',
    ];

    /** Seconds past the expected next sync before the admin page calls the game server late, then not syncing. */
    public const GRACE_SECONDS = 15;

    public static function record(?string $world, int $nextSync, array $onlineKeys, int $sent, int $delivered): void
    {
        static::updateOrCreate(['world' => (string) $world], [
            'last_sync_at' => now(),
            'next_sync' => $nextSync,
            'online_count' => count($onlineKeys),
            'online_keys' => array_values($onlineKeys),
            'last_sent' => $sent,
            'last_delivered' => $delivered,
        ]);
    }

    /** The most recent sync of any world, or null before the game server ever called. */
    public static function latest(): ?self
    {
        return static::orderByDesc('last_sync_at')->first();
    }

    public function expectedNextAt(): Carbon
    {
        return $this->last_sync_at->copy()->addSeconds($this->next_sync);
    }

    /**
     * ok: on schedule; late: past the expected time plus the grace; down: no sync for 3 intervals plus the grace
     * (the game server is offline, can't reach the site, or the sync keeps failing).
     */
    public function state(): string
    {
        $overdue = $this->expectedNextAt()->diffInSeconds(now(), false);

        return match (true) {
            $overdue <= self::GRACE_SECONDS => 'ok',
            $overdue <= 2 * $this->next_sync + self::GRACE_SECONDS => 'late',
            default => 'down',
        };
    }

    /** Status for the admin page script (times as unix seconds so the browser counts with its own clock offset). */
    public static function forPage(): array
    {
        $latest = static::latest();

        return [
            'now' => now()->timestamp,
            'synced' => $latest !== null,
            'last_sync_at' => $latest?->last_sync_at->timestamp,
            'next_sync' => $latest?->next_sync,
            'next_at' => $latest?->expectedNextAt()->timestamp,
            'state' => $latest?->state(),
            'online_count' => $latest?->online_count,
            'world' => $latest?->world,
            'pending' => AccountStorageItem::pending()->count(),
            'delivered_total' => AccountStorageItem::where('status', AccountStorageItem::STATUS_DELIVERED)->count(),
        ];
    }

    /** Online name keys of all worlds that synced recently (not "down"). */
    public static function onlineKeys(): array
    {
        return static::all()
            ->reject(fn (self $s) => $s->state() === 'down')
            ->flatMap(fn (self $s) => $s->online_keys ?? [])
            ->unique()
            ->values()
            ->all();
    }
}
