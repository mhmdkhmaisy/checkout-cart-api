<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The remaster game cache (App\Support\CacheChannel "remaster"): its own file list and patches, exact copies of the
 * live cache_files / cache_patches structure (same columns, keys and unique version), empty. The live tables are
 * not touched.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('remaster_cache_files')) {
            DB::statement('CREATE TABLE remaster_cache_files LIKE cache_files');
        }
        if (!Schema::hasTable('remaster_cache_patches')) {
            DB::statement('CREATE TABLE remaster_cache_patches LIKE cache_patches');
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('remaster_cache_patches');
        Schema::dropIfExists('remaster_cache_files');
    }
};
