<?php

namespace App\Console\Commands;

use App\Models\WikiImport;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;

/**
 * Deletes old wiki data imports (plan section 3): keeps the newest --keep imports, and never touches the
 * published import or drafts. Deleting an import deletes its data rows (cascade); pages are not affected.
 * Scheduled weekly (app/Console/Kernel.php).
 */
class WikiPruneImportsCommand extends Command
{
    protected $signature = 'wiki:prune-imports
        {--keep=10 : How many of the newest imports to keep, whatever their status}
        {--dry-run : List what would be deleted without deleting}';

    protected $description = 'Delete superseded and discarded wiki data imports older than the newest ones';

    public function handle(): int
    {
        $keep = max(1, (int) $this->option('keep'));
        $keepIds = WikiImport::orderByDesc('id')->limit($keep)->pluck('id');

        $old = WikiImport::whereNotIn('id', $keepIds)
            ->whereIn('status', [WikiImport::SUPERSEDED, 'discarded'])
            ->orderBy('id')
            ->get(['id', 'status', 'source_commit', 'created_at']);

        if ($old->isEmpty()) {
            $this->info("Nothing to prune (keeping the newest {$keep} imports).");

            return self::SUCCESS;
        }

        $this->table(['Import', 'Status', 'Commit', 'Uploaded'], $old->map(fn ($i) => [
            '#' . $i->id, $i->status, substr((string) $i->source_commit, 0, 10), $i->created_at?->toDateTimeString(),
        ])->all());

        if ($this->option('dry-run')) {
            $this->info("Dry run: {$old->count()} imports would be deleted.");

            return self::SUCCESS;
        }

        foreach ($old as $import) {
            $import->delete(); // data rows go with it (cascade)
        }
        Log::info('Wiki data imports pruned', ['ids' => $old->pluck('id')->all(), 'kept' => $keep]);
        $this->info("Deleted {$old->count()} old imports.");

        return self::SUCCESS;
    }
}
