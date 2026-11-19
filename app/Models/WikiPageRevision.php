<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One saved version of a wiki page (every save writes one). */
class WikiPageRevision extends Model
{
    public const UPDATED_AT = null;

    protected $fillable = ['page_id', 'title', 'summary', 'content', 'category_id', 'status', 'user_id', 'note'];

    public function page(): BelongsTo
    {
        return $this->belongsTo(WikiPage::class, 'page_id')->withTrashed();
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
