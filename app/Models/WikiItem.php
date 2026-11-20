<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** An item from one wiki import. `item_id` is the game id. */
class WikiItem extends Model
{
    public const SLOTS = [
        'FULL_HELMET', 'HAT', 'FULL_MASK', 'PLATEBODY', 'BODY', 'LEGS', 'GLOVES', 'BOOTS', 'CAPE', 'AMULET',
        'RING', 'SHIELD', 'ARROWS', 'AURA', 'PET', 'WEAPON',
    ];

    // Bundle key => column (they match; kept as a list for the importer and the stats block).
    public const BONUSES = [
        'attack_stab', 'attack_slash', 'attack_crush', 'attack_magic', 'attack_range',
        'defence_stab', 'defence_slash', 'defence_crush', 'defence_magic', 'defence_range',
        'defence_summoning', 'strength', 'ranged_strength', 'magic_damage', 'prayer',
        'absorb_melee', 'absorb_magic', 'absorb_ranged',
    ];

    public $timestamps = false;

    protected $guarded = [];

    protected $casts = [
        'stackable' => 'boolean',
        'tradeable' => 'boolean',
        'is_weapon' => 'boolean',
        'two_handed' => 'boolean',
        'is_bond' => 'boolean',
        'requirements' => 'array',
        'pet_effects' => 'array',
    ];

    /** A pet: a PET-slot item, or any item BossPetFactory registers (items[].pet, pet_npc_id set). */
    public function isPet(): bool
    {
        return $this->slot === 'PET' || $this->pet_npc_id !== null;
    }
}
