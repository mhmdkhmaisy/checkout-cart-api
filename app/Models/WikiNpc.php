<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** An NPC from one wiki import. `npc_id` is the game id; `id` is only the row. */
class WikiNpc extends Model
{
    public $timestamps = false;

    protected $guarded = [];

    protected $casts = [
        'aggressive' => 'boolean',
        'attackable' => 'boolean',
        'teleports' => 'array',
        'kill_requirements' => 'array',
    ];
}
