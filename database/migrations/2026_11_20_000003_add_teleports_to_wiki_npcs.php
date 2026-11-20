<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Optional bundle fields (schema version 1, added 2026-11-20): npcs[].teleports (the teleport menu entries that lead to
 * the NPC, with their access requirements) and npcs[].killRequirements (kills of other NPCs needed before it can be
 * attacked). Stored as JSON; null when the bundle has none. The NPC infobox shows them.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('wiki_npcs', function (Blueprint $table) {
            $table->json('teleports')->nullable()->after('category');
            $table->json('kill_requirements')->nullable()->after('teleports');
        });
    }

    public function down(): void
    {
        Schema::table('wiki_npcs', function (Blueprint $table) {
            $table->dropColumn(['teleports', 'kill_requirements']);
        });
    }
};
