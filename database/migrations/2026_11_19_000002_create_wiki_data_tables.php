<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Wiki game data (docs/wiki-plan.md, section 3). Every import is a full snapshot of the game's export bundle;
 * the data rows carry import_id, so publishing or rolling back only changes which import is "published".
 */
return new class extends Migration
{
    public const BONUSES = [
        'attack_stab', 'attack_slash', 'attack_crush', 'attack_magic', 'attack_range',
        'defence_stab', 'defence_slash', 'defence_crush', 'defence_magic', 'defence_range',
        'defence_summoning', 'strength', 'ranged_strength', 'magic_damage', 'prayer',
        'absorb_melee', 'absorb_magic', 'absorb_ranged',
    ];

    public function up(): void
    {
        Schema::create('wiki_imports', function (Blueprint $table) {
            $table->id();
            $table->string('status', 16)->default('draft')->index(); // draft, published, superseded
            $table->unsignedSmallInteger('schema_version');
            $table->string('source_branch', 100);
            $table->string('source_commit', 64);
            $table->timestamp('generated_at')->nullable();
            $table->char('sha256', 64)->index();
            $table->unsignedInteger('body_bytes');
            $table->json('counts');
            $table->json('changes')->nullable();          // summary against the published import at upload time
            $table->unsignedBigInteger('compared_to_import_id')->nullable();
            $table->string('uploaded_via', 16);           // api, cli
            $table->timestamp('published_at')->nullable();
            $table->foreignId('published_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('wiki_npcs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('import_id')->constrained('wiki_imports')->cascadeOnDelete();
            $table->unsignedInteger('npc_id');
            $table->string('name');
            $table->text('examine')->nullable();
            $table->unsignedInteger('combat');
            $table->unsignedBigInteger('hitpoints');
            $table->unsignedBigInteger('armor');
            $table->unsignedInteger('max_hit');
            $table->unsignedTinyInteger('size');
            $table->unsignedSmallInteger('attack_speed');
            $table->boolean('aggressive');
            $table->boolean('attackable');
            $table->unsignedInteger('respawn_ticks');
            $table->unsignedSmallInteger('slayer_level');
            $table->string('drop_table_key', 100)->nullable();
            $table->string('category', 32)->nullable(); // optional bundle field (teleport group)
            $table->unique(['import_id', 'npc_id']);
            $table->index(['import_id', 'name']);
        });

        Schema::create('wiki_drop_tables', function (Blueprint $table) {
            $table->id();
            $table->foreignId('import_id')->constrained('wiki_imports')->cascadeOnDelete();
            $table->string('key', 100);
            $table->string('drop_rate_rule', 16);
            $table->json('npc_ids');
            $table->unique(['import_id', 'key']);
        });

        Schema::create('wiki_drops', function (Blueprint $table) {
            $table->id();
            $table->foreignId('import_id')->constrained('wiki_imports')->cascadeOnDelete();
            $table->string('table_key', 100);
            $table->unsignedSmallInteger('sort');
            $table->unsignedInteger('item_id');
            $table->unsignedBigInteger('min');
            $table->unsignedBigInteger('max');
            $table->unsignedBigInteger('chance');
            $table->string('kind', 8); // always, main, extra
            $table->boolean('rare');
            $table->index(['import_id', 'table_key', 'sort']);
            $table->index(['import_id', 'item_id']);
        });

        Schema::create('wiki_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('import_id')->constrained('wiki_imports')->cascadeOnDelete();
            $table->unsignedInteger('item_id');
            $table->string('name');
            $table->text('description')->nullable();
            $table->boolean('stackable');
            $table->boolean('tradeable');
            $table->string('slot', 16)->nullable();
            $table->boolean('is_weapon');
            $table->boolean('two_handed');
            $table->unsignedSmallInteger('attack_speed');
            foreach (self::BONUSES as $bonus) {
                $table->integer($bonus)->default(0);
            }
            $table->integer('crit_chance')->default(0);
            $table->integer('crit_damage')->default(0);
            $table->integer('drop_rate')->default(0);
            $table->integer('double_drop')->default(0);
            $table->unsignedSmallInteger('aoe')->default(0);
            $table->unsignedSmallInteger('hit_count')->default(1);
            $table->json('requirements')->nullable();
            $table->boolean('is_bond')->default(false); // optional bundle field
            $table->unique(['import_id', 'item_id']);
            $table->index(['import_id', 'name']);
            $table->index(['import_id', 'slot']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('wiki_items');
        Schema::dropIfExists('wiki_drops');
        Schema::dropIfExists('wiki_drop_tables');
        Schema::dropIfExists('wiki_npcs');
        Schema::dropIfExists('wiki_imports');
    }
};
