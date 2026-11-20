<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Optional bundle list (schema version 1, added 2026-11-20): lootTables, the rewards of loot boxes (caskets, boxes,
 * opened by clicking the item) and key chests (opened with a key). item_id is the box item, or for a chest its key.
 * rewards is [{item, name, amount, rarity, group}]; there are no weights: the wiki never shows a reward's chance.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('wiki_loot_tables', function (Blueprint $table) {
            $table->id();
            $table->foreignId('import_id')->constrained('wiki_imports')->cascadeOnDelete();
            $table->string('kind', 10); // box or chest
            $table->unsignedInteger('item_id');
            $table->string('name', 120);
            $table->json('rewards');
            $table->index(['import_id', 'item_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('wiki_loot_tables');
    }
};
