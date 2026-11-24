<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Account Storage: when the game server last called POST /api/storage/sync, one row per world. The admin page
     * uses it for the "next delivery check" countdown, the "game server not syncing" warning and the online tag on
     * pending items. Kept in the database because production has no working cache store.
     */
    public function up(): void
    {
        Schema::create('account_storage_sync_status', function (Blueprint $table) {
            $table->id();
            $table->string('world', 50)->unique();         // server_id from the sync ("" when the server sends none)
            $table->dateTime('last_sync_at');
            $table->unsignedSmallInteger('next_sync');     // seconds the server was told to wait
            $table->unsignedInteger('online_count');
            $table->mediumText('online_keys');             // JSON list of AccountStorageItem::key() of the online names
            $table->unsignedInteger('last_sent')->default(0);
            $table->unsignedInteger('last_delivered')->default(0);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('account_storage_sync_status');
    }
};
