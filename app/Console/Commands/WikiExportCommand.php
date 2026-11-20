<?php

namespace App\Console\Commands;

use App\Models\WikiPage;
use Illuminate\Console\Command;
use Illuminate\Support\Str;

/**
 * Writes wiki pages from the database into .wiki files in the repo (the format wiki:page reads), so text written in
 * the site editor can be kept in git and reloaded elsewhere. A page that already has a file under resources/wiki
 * (found by slug for articles, by game id for NPC and item pages) is written back to that file; others get a new
 * file: <dir>/<slug>.wiki, <dir>/monsters/<npc id>.wiki or <dir>/items/<item id>.wiki.
 *
 * Without arguments it exports the pages whose text changed on the site since their last load or export (and pages
 * written on the site that have no file yet). Each exported page is marked as matching its file, so wiki:page will
 * load later edits of that file again.
 */
class WikiExportCommand extends Command
{
    protected $signature = 'wiki:export
        {slugs?* : Only these pages (their /wiki/ slug)}
        {--all : Every page with text, not only the ones changed on the site}
        {--dir=resources/wiki : Folder for pages that have no file yet}
        {--dry-run : Show what would be written}';

    protected $description = 'Write wiki pages edited on the site back into .wiki files';

    public function handle(): int
    {
        $dir = $this->option('dir');
        if (!str_starts_with($dir, '/') && !preg_match('/^[A-Za-z]:[\\\\\/]/', $dir)) {
            $dir = base_path($dir);
        }
        $dir = rtrim($dir, '/\\');
        $dry = (bool) $this->option('dry-run');
        $files = $this->existingFiles(base_path('resources/wiki'));

        $query = WikiPage::with('category')->orderBy('type')->orderBy('slug');
        if ($slugs = $this->argument('slugs')) {
            $query->whereIn('slug', $slugs);
            $missing = array_diff($slugs, (clone $query)->pluck('slug')->all());
            foreach ($missing as $slug) {
                $this->error("No page /wiki/$slug");
            }
        } else {
            $query->where('content', '<>', '');
        }

        $written = 0;
        foreach ($query->get() as $page) {
            if (!$slugs && !$this->option('all') && !$page->editedSinceSync()) {
                continue;
            }
            $key = $page->type === 'article' ? 'article:' . $page->slug : $page->type . ':' . $page->subject_id;
            $path = $files[$key] ?? match ($page->type) {
                'npc' => "$dir/monsters/{$page->subject_id}.wiki",
                'item' => "$dir/items/{$page->subject_id}.wiki",
                default => "$dir/{$page->slug}.wiki",
            };
            $rel = ltrim(str_replace([base_path(), '\\'], ['', '/'], $path), '/');
            $text = $this->render($page);
            if (is_file($path) && str_replace("\r\n", "\n", file_get_contents($path)) === $text) {
                $this->line("Unchanged: $rel");
            } elseif ($dry) {
                $this->info((is_file($path) ? 'Would update ' : 'Would create ') . $rel);
            } else {
                if (!is_dir(dirname($path))) {
                    mkdir(dirname($path), 0755, true);
                }
                file_put_contents($path, $text);
                $this->info((isset($files[$key]) ? 'Updated ' : 'Created ') . "$rel (/wiki/{$page->slug})");
                $written++;
            }
            if (!$dry) {
                $page->markSynced();
            }
        }
        $this->info(($dry ? 'Dry run' : "Wrote $written files") . '.');

        return self::SUCCESS;
    }

    /** The page as a .wiki file: header, "===", text. */
    private function render(WikiPage $page): string
    {
        $head = [];
        if ($page->type !== 'article') {
            $head[] = "type: {$page->type}";
            $head[] = "subject: {$page->subject_id}";
        }
        if ($page->type === 'article' || !$page->title_from_data) {
            $head[] = "title: {$page->title}";
        }
        if ($page->type === 'article' || $page->slug !== Str::slug($page->title)) {
            $head[] = "slug: {$page->slug}";
        }
        if ($page->category) {
            $head[] = "category: {$page->category->name}";
        }
        if ($page->summary !== null && $page->summary !== '') {
            $head[] = 'summary: ' . str_replace(["\r", "\n"], ' ', $page->summary);
        }
        $head[] = "status: {$page->status}";

        return implode("\n", $head) . "\n===\n" . trim(str_replace(["\r\n", "\r"], "\n", (string) $page->content), "\n") . "\n";
    }

    /** "article:<slug>" / "npc:<id>" / "item:<id>" => path of every .wiki file under resources/wiki. */
    private function existingFiles(string $root): array
    {
        $map = [];
        if (!is_dir($root)) {
            return $map;
        }
        $it = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($root, \FilesystemIterator::SKIP_DOTS));
        foreach ($it as $file) {
            if (strtolower($file->getExtension()) !== 'wiki') {
                continue;
            }
            $raw = str_replace("\r\n", "\n", file_get_contents($file->getPathname()));
            $head = [];
            foreach (explode("\n", explode("\n===\n", $raw, 2)[0]) as $line) {
                if (preg_match('/^\s*([a-z_]+)\s*:\s*(.*?)\s*$/i', $line, $m)) {
                    $head[strtolower($m[1])] = $m[2];
                }
            }
            $type = strtolower($head['type'] ?? 'article');
            $key = $type === 'article'
                ? 'article:' . Str::slug($head['slug'] ?? $head['title'] ?? '')
                : $type . ':' . ($head['subject'] ?? '');
            $map[$key] ??= $file->getPathname();
        }

        return $map;
    }
}
