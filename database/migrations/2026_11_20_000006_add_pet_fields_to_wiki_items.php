<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Optional bundle field items[].pet (schema version 1, added 2026-11-20): every pet BossPetFactory registers, also
 * the ones whose item isn't a PET-slot item. npc is the NPC that follows the player, effects the player-facing lines.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('wiki_items', function (Blueprint $table) {
            $table->unsignedInteger('pet_npc_id')->nullable()->after('is_bond');
            $table->json('pet_effects')->nullable()->after('pet_npc_id');
        });
    }

    public function down(): void
    {
        Schema::table('wiki_items', function (Blueprint $table) {
            $table->dropColumn(['pet_npc_id', 'pet_effects']);
        });
    }
};
