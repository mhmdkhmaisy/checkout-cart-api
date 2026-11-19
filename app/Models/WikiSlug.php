<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** An old slug of a wiki page: /wiki/{old} redirects to the page's current URL. */
class WikiSlug extends Model
{
    public const UPDATED_AT = null;

    protected $fillable = ['slug', 'page_id'];
}
