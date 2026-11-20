<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * NPCs and items an editor hid from the wiki (WikiHiddenSubject). Kept by game id, so a hidden id stays hidden
 * through every later import.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('wiki_hidden_subjects', function (Blueprint $table) {
            $table->id();
            $table->string('type', 8); // npc or item
            $table->unsignedInteger('subject_id');
            $table->foreignId('hidden_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['type', 'subject_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('wiki_hidden_subjects');
    }
};
