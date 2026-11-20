<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Optional bundle field (schema version 1, added 2026-11-20): npcs[].slayerTask, the Slayer task tier the NPC can be
 * given for (Easy, Medium, Hard, Boss, Galactic or Blood). Null when it is never a Slayer task. The "Slayer monsters"
 * list and the NPC infobox use it (the game has no Slayer levels, so slayer_level is always 0).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('wiki_npcs', function (Blueprint $table) {
            $table->string('slayer_task', 20)->nullable()->after('slayer_level');
        });
    }

    public function down(): void
    {
        Schema::table('wiki_npcs', function (Blueprint $table) {
            $table->dropColumn('slayer_task');
        });
    }
};
