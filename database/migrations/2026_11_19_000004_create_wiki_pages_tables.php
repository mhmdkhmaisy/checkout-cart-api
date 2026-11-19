<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Wiki pages (docs/wiki-plan.md, section 4). Page text is wiki markup (App\Services\Wiki\WikiMarkup); every save
 * also writes a revision. NPC and item pages are linked to the game id (type + subject_id), not to a name.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('wiki_categories', function (Blueprint $table) {
            $table->id();
            $table->string('name', 100);
            $table->string('slug', 120)->unique();
            $table->string('description', 255)->nullable();
            $table->unsignedSmallInteger('sort')->default(0);
            $table->timestamps();
        });

        Schema::create('wiki_pages', function (Blueprint $table) {
            $table->id();
            $table->string('slug', 150)->unique();
            $table->string('title', 150);
            $table->string('type', 10)->default('article'); // article, npc, item
            $table->unsignedInteger('subject_id')->nullable();
            $table->boolean('title_from_data')->default(false);
            $table->string('summary', 255)->nullable();
            $table->longText('content');
            $table->foreignId('category_id')->nullable()->constrained('wiki_categories')->nullOnDelete();
            $table->string('status', 10)->default('draft'); // draft, published
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('published_at')->nullable();
            $table->timestamps();
            $table->softDeletes();
            $table->unique(['type', 'subject_id']); // one page per NPC / item (articles have no subject)
            $table->index(['status', 'updated_at']);
            $table->index('title');
        });

        Schema::create('wiki_page_revisions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('page_id')->constrained('wiki_pages')->cascadeOnDelete();
            $table->string('title', 150);
            $table->string('summary', 255)->nullable();
            $table->longText('content');
            $table->unsignedBigInteger('category_id')->nullable();
            $table->string('status', 10);
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('note', 255)->nullable();
            $table->timestamp('created_at')->nullable();
            $table->index(['page_id', 'id']);
        });

        Schema::create('wiki_slugs', function (Blueprint $table) {
            $table->id();
            $table->string('slug', 150)->unique(); // an old slug; 301s to the page's current one
            $table->foreignId('page_id')->constrained('wiki_pages')->cascadeOnDelete();
            $table->timestamp('created_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('wiki_slugs');
        Schema::dropIfExists('wiki_page_revisions');
        Schema::dropIfExists('wiki_pages');
        Schema::dropIfExists('wiki_categories');
    }
};
