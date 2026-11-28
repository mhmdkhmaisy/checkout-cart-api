<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * A themed store sale: a name, a theme, a time window and its rules (StoreSaleRule).
 * Prices are worked out by App\Services\Store\StorePricing. See docs/discounts-plan.md.
 */
class StoreSale extends Model
{
    use SoftDeletes;

    /** Largest percent a rule may take off (owner's decision, 2026-11-28). */
    public const MAX_PERCENT = \App\Services\Store\SalePriceCalculator::MAX_PERCENT;

    protected $fillable = [
        'name',
        'theme',
        'headline',
        'subtitle',
        'accent_color',
        'starts_at',
        'ends_at',
        'is_active',
        'priority',
        'show_countdown',
        'announced_at',
    ];

    protected $casts = [
        'starts_at' => 'datetime',
        'ends_at' => 'datetime',
        'announced_at' => 'datetime',
        'is_active' => 'boolean',
        'show_countdown' => 'boolean',
        'priority' => 'integer',
    ];

    public function rules()
    {
        return $this->hasMany(StoreSaleRule::class, 'sale_id');
    }

    /** Switched on and running now: starts_at <= now < ends_at. */
    public function scopeLive($query, $at = null)
    {
        $at = $at ?: now();

        return $query->where('is_active', true)
            ->where('starts_at', '<=', $at)
            ->where('ends_at', '>', $at);
    }

    public function isLive($at = null): bool
    {
        $at = $at ?: now();

        return $this->is_active && $this->starts_at <= $at && $this->ends_at > $at;
    }

    /** scheduled, live, ended or off. */
    public function getStatusAttribute(): string
    {
        if (!$this->is_active) {
            return 'off';
        }
        if (now()->lt($this->starts_at)) {
            return 'scheduled';
        }

        return now()->lt($this->ends_at) ? 'live' : 'ended';
    }
}
