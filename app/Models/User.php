<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

class User extends Authenticatable
{
    use HasFactory, Notifiable;

    protected $fillable = [
        'username',
        'password',
        'rights',
    ];

    protected $hidden = [
        'password',
        'remember_token',
    ];

    protected $casts = [
        'rights' => 'integer',
        'reforged_preview' => 'boolean',
        'wiki_editor' => 'boolean',
        'created_at' => 'datetime',
        'updated_at' => 'datetime',
    ];

    public function isOwner(): bool
    {
        return $this->rights === 4;
    }

    /** Wiki editors may open the private wiki and edit pages; nothing else (docs/wiki-plan.md). */
    public function isWikiEditor(): bool
    {
        return (bool) $this->wiki_editor;
    }

    /** May use the wiki while it is private, and edit it. */
    public function canEditWiki(): bool
    {
        return $this->isOwner() || $this->isWikiEditor();
    }

    public function getAuthIdentifierName()
    {
        return 'id';
    }

    public function getAuthPassword()
    {
        return $this->password;
    }
}
