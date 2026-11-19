<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Str;

/**
 * A wiki page. `content` is wiki markup (App\Services\Wiki\WikiMarkup). NPC and item pages carry the game id in
 * `subject_id`; with `title_from_data` their title follows the game's name. Save through App\Services\Wiki\WikiPages
 * so every change gets a revision.
 */
class WikiPage extends Model
{
    use SoftDeletes;

    public const TYPES = ['article', 'npc', 'item'];

    // First path segments under /wiki that are routes, so no page may use them as its slug.
    public const RESERVED_SLUGS = ['search', 'npc', 'item', 'manage', 'category', 'list', 'random', 'special', 'new'];

    protected $fillable = [
        'slug', 'title', 'type', 'subject_id', 'title_from_data', 'summary', 'content', 'category_id', 'status',
        'created_by', 'updated_by', 'published_at',
    ];

    protected $casts = [
        'title_from_data' => 'boolean',
        'published_at' => 'datetime',
    ];

    public function category(): BelongsTo
    {
        return $this->belongsTo(WikiCategory::class, 'category_id');
    }

    public function revisions(): HasMany
    {
        return $this->hasMany(WikiPageRevision::class, 'page_id')->orderByDesc('id');
    }

    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function editor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }

    public function scopePublished(Builder $query): Builder
    {
        return $query->where('status', 'published');
    }

    public function isPublished(): bool
    {
        return $this->status === 'published';
    }

    public function url(): string
    {
        return route('wiki.page', $this->slug);
    }

    public static function forSubject(string $type, int $id): ?self
    {
        return static::where('type', $type)->where('subject_id', $id)->first();
    }

    /** A free slug for $text (adds -2, -3... when taken, also by an old slug of another page). */
    public static function uniqueSlug(string $text, ?int $ignorePageId = null): string
    {
        $base = Str::slug($text) ?: 'page';
        $base = Str::limit($base, 140, '');
        if (in_array($base, self::RESERVED_SLUGS, true)) {
            $base .= '-page';
        }

        $slug = $base;
        for ($n = 2; self::slugTaken($slug, $ignorePageId); $n++) {
            $slug = "{$base}-{$n}";
        }

        return $slug;
    }

    public static function slugTaken(string $slug, ?int $ignorePageId = null): bool
    {
        $page = static::withTrashed()->where('slug', $slug)->when($ignorePageId, fn ($q) => $q->where('id', '!=', $ignorePageId))->exists();
        $old = WikiSlug::where('slug', $slug)->when($ignorePageId, fn ($q) => $q->where('page_id', '!=', $ignorePageId))->exists();

        return $page || $old;
    }
}
