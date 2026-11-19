<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * One upload of the game's wiki data bundle (a full snapshot). Exactly one import is "published" at a time;
 * the wiki only ever shows that one (see App\Services\Wiki\WikiData).
 */
class WikiImport extends Model
{
    public const DRAFT = 'draft';
    public const PUBLISHED = 'published';
    public const SUPERSEDED = 'superseded';

    protected $fillable = [
        'status', 'schema_version', 'source_branch', 'source_commit', 'generated_at', 'sha256', 'body_bytes',
        'counts', 'changes', 'compared_to_import_id', 'uploaded_via', 'published_at', 'published_by',
    ];

    protected $casts = [
        'counts' => 'array',
        'changes' => 'array',
        'generated_at' => 'datetime',
        'published_at' => 'datetime',
    ];

    public static function published(): ?self
    {
        return static::where('status', self::PUBLISHED)->latest('published_at')->first();
    }

    public function scopeNewestFirst(Builder $query): Builder
    {
        return $query->orderByDesc('id');
    }

    public function publisher(): BelongsTo
    {
        return $this->belongsTo(User::class, 'published_by');
    }

    public function npcs(): HasMany
    {
        return $this->hasMany(WikiNpc::class, 'import_id');
    }

    public function dropTables(): HasMany
    {
        return $this->hasMany(WikiDropTable::class, 'import_id');
    }

    public function drops(): HasMany
    {
        return $this->hasMany(WikiDrop::class, 'import_id');
    }

    public function items(): HasMany
    {
        return $this->hasMany(WikiItem::class, 'import_id');
    }

    public function shortCommit(): string
    {
        return substr($this->source_commit, 0, 10);
    }
}
