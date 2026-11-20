<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * wiki_pages.synced_revision_id: the revision last loaded from (wiki:page) or written to (wiki:export) a .wiki file
 * in the repo. wiki:page refuses to overwrite a page whose text changed on the site after it, unless --force.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('wiki_pages', function (Blueprint $table) {
            $table->unsignedBigInteger('synced_revision_id')->nullable()->after('status');
        });

        // Pages already loaded from files: their latest "Loaded from" revision is the synced one.
        $rows = DB::table('wiki_page_revisions')
            ->where('note', 'like', 'Loaded from %')
            ->selectRaw('page_id, MAX(id) AS id')
            ->groupBy('page_id')
            ->get();
        foreach ($rows as $row) {
            DB::table('wiki_pages')->where('id', $row->page_id)->update(['synced_revision_id' => $row->id]);
        }
    }

    public function down(): void
    {
        Schema::table('wiki_pages', function (Blueprint $table) {
            $table->dropColumn('synced_revision_id');
        });
    }
};
