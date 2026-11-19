<?php

namespace App\Console\Commands;

use App\Models\WikiImport;
use App\Services\Wiki\WikiImporter;
use Illuminate\Console\Command;

/**
 * Loads a wiki data bundle from a file, the same way POST /api/wiki/import does. For local testing (the remaster
 * repo's docs/wiki/api/sample-bundle.json) and as a fallback if the host blocks large uploads.
 */
class WikiImportCommand extends Command
{
    protected $signature = 'wiki:import
        {file : Path to the bundle (.json, or .json.gz)}
        {--publish : Publish the import straight away instead of leaving it as a draft}
        {--stubs : With --publish: create draft stub pages for new NPCs and items that have no page}';

    protected $description = 'Import a wiki data bundle (game NPCs, drop tables and items) from a file';

    public function handle(WikiImporter $importer): int
    {
        $file = $this->argument('file');
        if (!is_file($file) || !is_readable($file)) {
            $this->error("Can't read $file");

            return self::FAILURE;
        }

        $body = file_get_contents($file);
        if (str_ends_with(strtolower($file), '.gz')) {
            $body = @gzdecode($body, (int) config('wiki.max_bundle_bytes') + 1);
            if ($body === false) {
                $this->error('Not valid gzip, or too large uncompressed.');

                return self::FAILURE;
            }
        }
        if (strlen($body) > (int) config('wiki.max_bundle_bytes')) {
            $this->error('The bundle is larger than the limit (wiki.max_bundle_bytes).');

            return self::FAILURE;
        }

        $result = $importer->import($body, 'cli');

        if ($result['status'] === 'invalid') {
            $this->error('The bundle was refused:');
            foreach ($result['errors'] as $error) {
                $this->line("  - $error");
            }

            return self::FAILURE;
        }

        /** @var WikiImport $import */
        $import = $result['import'];
        if ($result['status'] === 'unchanged') {
            $this->info("Unchanged: same bundle as import #{$import->id} ({$import->status}).");
        } else {
            $this->info("Stored import #{$import->id} as a draft ({$import->source_branch} @ {$import->shortCommit()}).");
            $this->table(['', 'Added', 'Changed', 'Removed'], collect($result['changes'])->map(
                fn ($c, $kind) => [$kind, $c['added'], $c['changed'], $c['removed']]
            )->values()->all());
        }

        if ($this->option('publish') && $import->status !== WikiImport::PUBLISHED) {
            $report = $importer->publish($import, null, (bool) $this->option('stubs'));
            $this->info("Published import #{$import->id}: {$report['renamed']} page titles followed the game's names, {$report['stubs']} stub pages created.");
        }

        return self::SUCCESS;
    }
}
