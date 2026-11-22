<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * The Discord messages an update was posted as, per live webhook, so a later
     * "re-send" can edit or replace them instead of posting a second copy.
     */
    public function up(): void
    {
        Schema::create('update_discord_posts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('update_id')->constrained('updates')->cascadeOnDelete();
            $table->foreignId('webhook_id')->constrained('webhooks')->cascadeOnDelete();
            $table->json('message_ids');                 // Discord message ids, in post order
            $table->string('last_action', 20);           // sent | edited | reposted
            $table->dateTime('first_sent_at');
            $table->dateTime('last_sent_at');
            $table->timestamps();

            $table->unique(['update_id', 'webhook_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('update_discord_posts');
    }
};
