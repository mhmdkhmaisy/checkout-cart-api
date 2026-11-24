<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * An item an owner gave a player through Account Storage (docs/account-storage-plan.md). The game server picks
 * pending rows up with POST /api/storage/sync and reports the ones it gave; only that report marks a row delivered.
 */
class AccountStorageItem extends Model
{
    public const STATUS_PENDING = 'pending';
    public const STATUS_DELIVERED = 'delivered';
    public const STATUS_CANCELLED = 'cancelled';

    /** Largest amount the game can hold in one stack (Java int). */
    public const MAX_AMOUNT = 2147483647;

    protected $guarded = [];

    protected $casts = [
        'item_id' => 'integer',
        'amount' => 'integer',
        'sent_count' => 'integer',
        'last_sent_at' => 'datetime',
        'deferred_at' => 'datetime',
        'delivered_at' => 'datetime',
        'cancelled_at' => 'datetime',
    ];

    /**
     * The name used for matching: the game compares names case-insensitively and the claim requests send spaces as
     * "+", so "Big Mike", "big+mike" and " BIG  mike " are the same player.
     */
    public static function key(string $username): string
    {
        $name = str_replace(['+', '_'], ' ', $username);

        return mb_strtolower(trim(preg_replace('/\s+/', ' ', $name)));
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function canceller(): BelongsTo
    {
        return $this->belongsTo(User::class, 'cancelled_by');
    }

    public function scopePending(Builder $query): Builder
    {
        return $query->where('status', self::STATUS_PENDING);
    }

    public function scopeForPlayer(Builder $query, string $username): Builder
    {
        return $query->where('username_key', self::key($username));
    }

    public function isPending(): bool
    {
        return $this->status === self::STATUS_PENDING;
    }

    /** Delivered by the game after an owner had already cancelled it (it was on its way when cancelled). */
    public function deliveredAfterCancel(): bool
    {
        return $this->status === self::STATUS_DELIVERED && $this->cancelled_at !== null;
    }
}
