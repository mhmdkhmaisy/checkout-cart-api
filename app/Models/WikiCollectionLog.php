<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * One collection log of the game (CollectionLogFactory) from a wiki data import. npc_ids: the NPCs whose kills fill
 * it; item_id: the box or key it is about; items: [{item, name}] in the game's order; reward / bonus: {item, name,
 * amount} paid on completion. Shown by the {{log}} block.
 */
class WikiCollectionLog extends Model
{
    public $timestamps = false;

    protected $guarded = [];

    protected $casts = [
        'npc_ids' => 'array',
        'items' => 'array',
        'reward' => 'array',
        'bonus' => 'array',
    ];

    /** The tabs of the game's collection log window, with the label the wiki shows. */
    public const TYPES = [
        'MONSTERS' => 'Monsters',
        'ZONES' => 'Zones',
        'BOSSES' => 'Bosses',
        'BOXES' => 'Boxes',
        'MINIGAMES' => 'Minigames',
        'SEASONAL' => 'Seasonal',
    ];

    public function typeLabel(): string
    {
        return self::TYPES[$this->type] ?? ucfirst(strtolower($this->type));
    }
}
