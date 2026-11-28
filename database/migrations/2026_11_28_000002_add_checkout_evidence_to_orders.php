<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// What the buyer did at checkout, kept as dispute evidence (docs: CLAUDE.md, "Dispute response PDF").
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->string('checkout_ip', 45)->nullable()->after('currency');
            $table->string('checkout_user_agent', 255)->nullable()->after('checkout_ip');
            $table->timestamp('terms_accepted_at')->nullable()->after('checkout_user_agent');
            $table->string('terms_version', 16)->nullable()->after('terms_accepted_at');
        });
    }

    public function down(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->dropColumn(['checkout_ip', 'checkout_user_agent', 'terms_accepted_at', 'terms_version']);
        });
    }
};
