<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Store sales (themed discount campaigns) and their rules. See docs/discounts-plan.md.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('store_sales', function (Blueprint $table) {
            $table->id();
            $table->string('name', 100);
            $table->string('theme', 40)->default('custom');
            $table->string('headline', 120)->nullable();
            $table->string('subtitle', 255)->nullable();
            $table->string('accent_color', 9)->nullable();
            $table->dateTime('starts_at');
            $table->dateTime('ends_at');
            $table->boolean('is_active')->default(true);
            $table->integer('priority')->default(0);
            $table->boolean('show_countdown')->default(true);
            $table->dateTime('announced_at')->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['is_active', 'starts_at', 'ends_at']);
        });

        Schema::create('store_sale_rules', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('sale_id');
            $table->string('scope', 10);            // store | category | product
            $table->unsignedBigInteger('target_id')->nullable();
            $table->string('type', 12);             // percent | fixed_price | exclude
            $table->decimal('value', 10, 2)->nullable();
            $table->timestamps();

            $table->index('sale_id');
            $table->index(['scope', 'target_id']);
        });

        Schema::table('products', function (Blueprint $table) {
            $table->boolean('no_sale')->default(false)->after('is_active');
        });

        Schema::table('orders', function (Blueprint $table) {
            $table->decimal('original_amount', 10, 2)->nullable()->after('amount');
            $table->decimal('discount_amount', 10, 2)->default(0)->after('original_amount');
            $table->unsignedBigInteger('sale_id')->nullable()->after('discount_amount');
        });

        Schema::table('order_items', function (Blueprint $table) {
            $table->decimal('original_price', 10, 2)->nullable()->after('price');
            $table->decimal('discount_percent', 5, 2)->nullable()->after('original_price');
            $table->unsignedBigInteger('sale_id')->nullable()->after('discount_percent');
        });
    }

    public function down(): void
    {
        Schema::table('order_items', function (Blueprint $table) {
            $table->dropColumn(['original_price', 'discount_percent', 'sale_id']);
        });
        Schema::table('orders', function (Blueprint $table) {
            $table->dropColumn(['original_amount', 'discount_amount', 'sale_id']);
        });
        Schema::table('products', function (Blueprint $table) {
            $table->dropColumn('no_sale');
        });
        Schema::dropIfExists('store_sale_rules');
        Schema::dropIfExists('store_sales');
    }
};
