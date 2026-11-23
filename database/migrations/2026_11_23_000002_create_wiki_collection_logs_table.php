<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Optional bundle list (schema version 1, added 2026-11-23): collectionLogs, the game's collection logs
 * (CollectionLogFactory) in the order the interface lists them. npc_ids are the NPCs whose kills fill the log, item_id
 * the box or key it is about (null when neither), items [{item, name}] the log's slots in the game's order, reward
 * {item, name, amount} what completing it pays and bonus [{item, name, amount}] extra items given with the reward.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('wiki_collection_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('import_id')->constrained('wiki_imports')->cascadeOnDelete();
            $table->unsignedSmallInteger('sort');
            $table->string('log_key', 80);
            $table->string('name', 120);
            $table->string('type', 20);
            $table->json('npc_ids');
            $table->unsignedInteger('item_id')->nullable();
            $table->json('items');
            $table->json('reward')->nullable();
            $table->json('bonus');
            $table->index(['import_id', 'log_key']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('wiki_collection_logs');
    }
};
