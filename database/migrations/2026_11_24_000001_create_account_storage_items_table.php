<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Account Storage (docs/account-storage-plan.md): items an owner gives a player from /admin. One row is one
     * item id + amount, given in one go by the game server's periodic POST /api/storage/sync. A row only becomes
     * "delivered" when the game server reports it gave it.
     */
    public function up(): void
    {
        Schema::create('account_storage_items', function (Blueprint $table) {
            $table->id();
            $table->string('username', 50);                    // game name as typed by the owner
            $table->string('username_key', 50);                // AccountStorageItem::key(): lower case, single spaces
            $table->unsignedInteger('item_id');
            $table->unsignedInteger('amount');                 // 1 .. 2,147,483,647 (Java int)
            $table->string('item_name', 100)->nullable();      // from the published wiki import, display only
            $table->uuid('batch_id');                          // rows added by one form submit
            $table->string('note', 255)->nullable();
            $table->string('status', 20)->default('pending'); // pending | delivered | cancelled
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->unsignedSmallInteger('sent_count')->default(0);
            $table->dateTime('last_sent_at')->nullable();
            $table->string('deferred_reason', 50)->nullable(); // last reason the game server could not give it
            $table->dateTime('deferred_at')->nullable();
            $table->dateTime('delivered_at')->nullable();
            $table->string('delivered_world', 50)->nullable();
            $table->foreignId('cancelled_by')->nullable()->constrained('users')->nullOnDelete();
            $table->dateTime('cancelled_at')->nullable();
            $table->timestamps();

            $table->index(['status', 'username_key']);
            $table->index('username_key');
            $table->index('batch_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('account_storage_items');
    }
};
