<?php

namespace App\Console\Commands;

use App\Models\WikiPage;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;

/**
 * Deletes wiki pages the way the owner's Delete button does (soft delete, history kept), for pages whose source file
 * was removed from resources/wiki. Each argument is a slug, or npc:<id> / item:<id> for an NPC or item page.
 *
 *   php artisan wiki:delete consumables-store npc:961 [--dry-run]
 */
class WikiDeleteCommand extends Command
{
    protected $signature = 'wiki:delete {pages* : slugs, or npc:<id> / item:<id>} {--dry-run : only show what would be deleted}';

    protected $description = 'Delete wiki pages by slug or game id (soft delete, history kept)';

    public function handle(): int
    {
        $deleted = $missing = 0;
        foreach ($this->argument('pages') as $ref) {
            $page = preg_match('/^(npc|item):(\d+)$/i', $ref, $m)
                ? WikiPage::where('type', strtolower($m[1]))->where('subject_id', (int) $m[2])->first()
                : WikiPage::where('slug', $ref)->first();
            if (!$page) {
                $this->line("<comment>No page:</comment> $ref");
                $missing++;
                continue;
            }
            if (!$this->option('dry-run')) {
                $page->delete();
                Log::info('Wiki page deleted', ['page' => $page->id, 'slug' => $page->slug, 'by' => 'wiki:delete']);
            }
            $this->line(($this->option('dry-run') ? 'Would delete ' : 'Deleted ') . "{$page->title} (/wiki/{$page->slug})");
            $deleted++;
        }
        $this->info(($this->option('dry-run') ? 'Would delete' : 'Deleted') . " $deleted page(s); $missing not found.");

        return self::SUCCESS;
    }
}
