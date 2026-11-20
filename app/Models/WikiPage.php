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

    /**
     * Whether the text was changed on the site since it was last loaded from or exported to a .wiki file
     * (wiki:page / wiki:export). A page never synced counts as changed once it has text (a stub has none).
     * Title-only changes (game renames on import) don't count.
     */
    public function editedSinceSync(): bool
    {
        if (!$this->synced_revision_id) {
            return trim((string) $this->content) !== '';
        }
        $synced = WikiPageRevision::whereKey($this->synced_revision_id)->value('content');

        return $synced === null || $synced !== $this->content;
    }

    /** Records the latest revision as matching its .wiki file. */
    public function markSynced(): void
    {
        $this->synced_revision_id = $this->revisions()->value('id');
        $this->saveQuietly();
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
