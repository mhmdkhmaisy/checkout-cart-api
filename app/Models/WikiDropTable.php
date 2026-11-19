<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** A drop table from one wiki import (`key` is the server's file name, e.g. npc_3224). */
class WikiDropTable extends Model
{
    public const RULES = ['normal', 'none', 'bondsOnly', 'elite'];

    public $timestamps = false;

    protected $guarded = [];

    protected $casts = [
        'npc_ids' => 'array',
    ];
}
