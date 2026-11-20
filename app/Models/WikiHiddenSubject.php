<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * An NPC or item hidden from the wiki by an editor ("Hide" on its page). Hidden ids drop out of lists, search,
 * "Dropped by" tables, the main page and random; their page is 404 for readers and shows a notice to editors.
 * Stored by game id, so it holds through every import. Read through App\Services\Wiki\WikiData::hiddenIds().
 */
class WikiHiddenSubject extends Model
{
    protected $fillable = ['type', 'subject_id', 'hidden_by'];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'hidden_by');
    }
}
