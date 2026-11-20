<?php

namespace App\Console\Commands;

use App\Models\WikiCategory;
use App\Models\WikiItem;
use App\Models\WikiNpc;
use App\Models\WikiPage;
use App\Services\Wiki\WikiData;
use App\Services\Wiki\WikiPages;
use App\Services\Wiki\WikiUpkeep;
use Illuminate\Console\Command;
use Illuminate\Support\Str;

/**
 * Creates or updates written wiki pages from markup files kept in the repo (resources/wiki/*.wiki), so pages
 * written outside the site (guides, monster articles) reach every environment with `git pull` + this command.
 * Running it again with an unchanged file does nothing; a changed file is saved as a new revision (history is kept).
 * The argument is one file or a folder (every *.wiki file in it).
 *
 * The file starts with a header, then the page text:
 *   title: Getting Started
 *   slug: getting-started
 *   category: Guides          (created if missing)
 *   summary: One line for search and lists.
 *   status: published         (or draft)
 *   ===
 *   ...wiki markup...
 *
 * NPC and item pages add `type: npc` (or item) and `subject: <game id>`. Their page is found by that id, so a stub
 * made earlier is filled in, not duplicated. Title, slug and category are optional for them: without a title the
 * page uses the game's name (and follows renames), without a slug or category it keeps the ones it has.
 *
 * Files only flow into the site: pages written in the site editor have no file until wiki:export writes one. A page
 * whose text was edited on the site since its last load or export is skipped (with an error) unless --force, so a
 * reload never silently drops an editor's work. `synced_revision_id` records the revision that matches the file.
 *
 * --stubs also creates an empty draft page for every [[npc:]] / [[item:]] / {{block npc= item=}} id the text uses
 * that has no page yet, titled with the game's name (or the link's text when the id is not in the published data).
 */
class WikiPageCommand extends Command
{
    protected $signature = 'wiki:page
        {file : A page file (resources/wiki/getting-started.wiki) or a folder of them (resources/wiki/monsters)}
        {--stubs : Create draft stub pages for the monsters and items the pages link to that have no page}
        {--dry-run : Show what would happen without saving}
        {--force : Also replace pages whose text was edited on the site since their last load or export}';

    protected $description = 'Create or update wiki pages from markup files in the repo';

    public function handle(WikiPages $pages, WikiData $data): int
    {
        $path = $this->argument('file');
        if (!file_exists($path) && file_exists(base_path($path))) {
            $path = base_path($path);
        }
        $files = is_dir($path) ? glob(rtrim($path, '/\\') . '/*.wiki') : [$path];
        sort($files);
        if (!$files) {
            $this->error("No .wiki files in $path");

            return self::FAILURE;
        }

        $failed = false;
        $contents = [];
        foreach ($files as $file) {
            $content = $this->load($file, $pages, $data);
            $content === null ? $failed = true : $contents[] = $content;
        }

        if ($this->option('stubs') && $contents) {
            $this->stubs(implode("\n", $contents), $pages, $data, (bool) $this->option('dry-run'));
        }

        return $failed ? self::FAILURE : self::SUCCESS;
    }

    /** Saves one file; returns its page text, or null when the file is wrong. */
    private function load(string $file, WikiPages $pages, WikiData $data): ?string
    {
        $name = basename($file);
        if (!is_file($file) || !is_readable($file)) {
            $this->error("Can't read $file");

            return null;
        }

        $raw = str_replace(["\r\n", "\r"], "\n", file_get_contents($file));
        $parts = explode("\n===\n", $raw, 2);
        if (count($parts) !== 2) {
            $this->error("$name: the file needs a header (title:, slug:, ...) and a line \"===\" before the page text.");

            return null;
        }
        $head = [];
        foreach (explode("\n", $parts[0]) as $line) {
            if (preg_match('/^\s*([a-z_]+)\s*:\s*(.*?)\s*$/i', $line, $m)) {
                $head[strtolower($m[1])] = $m[2];
            }
        }
        $content = trim($parts[1], "\n") . "\n";
        $type = strtolower($head['type'] ?? 'article');
        if (!in_array($type, ['article', 'npc', 'item'], true)) {
            $this->error("$name: type must be article, npc or item.");

            return null;
        }
        $subject = null;
        if ($type !== 'article') {
            $subject = ctype_digit($head['subject'] ?? '') ? (int) $head['subject'] : null;
            if ($subject === null) {
                $this->error("$name: a $type page needs \"subject: <game id>\".");

                return null;
            }
        }
        $status = ($head['status'] ?? 'published') === 'draft' ? 'draft' : 'published';
        $dry = (bool) $this->option('dry-run');

        // Find the page: articles by slug, NPC and item pages by their game id.
        if ($type === 'article') {
            if (empty($head['title'])) {
                $this->error("$name: the header needs a title.");

                return null;
            }
            $slug = Str::slug($head['slug'] ?? $head['title']);
            $page = WikiPage::where('slug', $slug)->first();
            if ($page && $page->type !== 'article') {
                $this->error("$name: /wiki/$slug is a {$page->type} page; choose another slug.");

                return null;
            }
        } else {
            $page = WikiPage::withTrashed()->where('type', $type)->where('subject_id', $subject)->first();
            if ($page?->trashed()) {
                $this->warn("$name: the $type $subject page was deleted on the site; skipped (restore it there first).");

                return $content;
            }
        }

        $title = $head['title'] ?? null;
        $fromData = false;
        if ($type !== 'article' && !$title) {
            $game = $data->importId() ? ($type === 'npc'
                ? WikiNpc::where('import_id', $data->importId())->where('npc_id', $subject)->value('name')
                : WikiItem::where('import_id', $data->importId())->where('item_id', $subject)->value('name')) : null;
            $title = $game ?? $page?->title ?? ucfirst($type) . " $subject";
            $fromData = $game !== null;
        }
        if ($type !== 'article') {
            $slug = isset($head['slug']) ? Str::slug($head['slug']) : ($page?->slug ?? Str::slug($title));
        }

        $categoryId = $type !== 'article' && !isset($head['category']) ? $page?->category_id : null;
        if (!empty($head['category'])) {
            $category = WikiCategory::where('name', $head['category'])->orWhere('slug', Str::slug($head['category']))->first();
            if (!$category && !$dry) {
                $category = WikiCategory::create(['name' => $head['category'], 'slug' => Str::slug($head['category']), 'sort' => (int) WikiCategory::max('sort') + 1]);
                $this->line("Created category {$category->name}.");
            }
            $categoryId = $category?->id;
        }

        $summary = $head['summary'] ?? null;
        $same = $page && $page->title === $title && $page->slug === $slug && $this->sameText($page->content, $content)
            && $page->status === $status && $page->summary === $summary && $page->category_id === $categoryId
            && (bool) $page->title_from_data === $fromData;
        $where = $type === 'article' ? "/wiki/$slug" : "$type $subject (/wiki/$slug)";

        if ($same) {
            $this->line("Unchanged: $where");
            if (!$dry && $page->synced_revision_id !== $page->revisions()->value('id')) {
                $page->markSynced();
            }
        } elseif ($page && !$this->sameText($page->content, $content) && $page->editedSinceSync() && !$this->option('force')) {
            // Someone changed the text on the site since this file was last loaded or exported: don't overwrite it.
            $this->error("Skipped $where: its text was edited on the site since it was last loaded from or exported to a file. "
                . "Run wiki:export to bring the site's text into the file, or --force to replace it (the site's text stays in the history).");

            return null;
        } elseif ($dry) {
            $this->info(($page ? 'Would update' : 'Would create') . " $where.");
        } else {
            $page = $pages->save($page, [
                'type' => $type,
                'subject_id' => $subject,
                'title' => $title,
                'slug' => $slug,
                'title_from_data' => $fromData,
                'summary' => $summary,
                'content' => $content,
                'category_id' => $categoryId,
                'status' => $status,
                'note' => 'Loaded from ' . $name,
            ], null, $page?->revisions()->value('id'));
            $page->markSynced();
            $this->info(($page->wasRecentlyCreated ? 'Created' : 'Updated') . ' ' . ($type === 'article' ? '' : "$type $subject ") . "/wiki/{$page->slug} ($status).");
        }

        return $content;
    }

    private function stubs(string $content, WikiPages $pages, WikiData $data, bool $dry): void
    {
        $refs = WikiUpkeep::references($content);
        $importId = $data->importId();
        $made = 0;
        $skipped = 0;
        foreach (['npc' => $refs['npc'], 'item' => $refs['item']] as $type => $ids) {
            if (!$ids) {
                continue;
            }
            // Pages that exist, including deleted ones (an owner deleted it on purpose: don't bring it back).
            $have = WikiPage::withTrashed()->where('type', $type)->whereIn('subject_id', $ids)->pluck('subject_id')->all();
            $names = !$importId ? [] : ($type === 'npc'
                ? WikiNpc::where('import_id', $importId)->whereIn('npc_id', $ids)->pluck('name', 'npc_id')->all()
                : WikiItem::where('import_id', $importId)->whereIn('item_id', $ids)->pluck('name', 'item_id')->all());

            foreach ($ids as $id) {
                if (in_array($id, $have)) {
                    $skipped++;
                    continue;
                }
                $name = $names[$id] ?? $this->linkText($content, $type, $id) ?? ucfirst($type) . " $id";
                if ($dry) {
                    $this->line("  would create stub: $type $id ($name)");
                    $made++;
                    continue;
                }
                $pages->save(null, [
                    'type' => $type,
                    'subject_id' => $id,
                    'title' => $name,
                    'slug' => Str::slug($name),
                    'title_from_data' => isset($names[$id]),
                    'content' => '',
                    'status' => 'draft',
                    'note' => 'Stub for a page that links to it',
                ], null);
                $made++;
            }
        }
        $this->info(($dry ? 'Would create' : 'Created') . " $made stub pages ($skipped already had a page).");
        if (!$importId) {
            $this->warn('No game data is published, so stubs were titled from the link text.');
        }
    }

    /** Same page text, ignoring line endings and blank lines at the ends (the site editor may store either). */
    private function sameText(?string $a, string $b): bool
    {
        $norm = fn ($t) => trim(str_replace(["\r\n", "\r"], "\n", (string) $t), "\n");

        return $norm($a) === $norm($b);
    }

    /** The text of the first [[type:id|text]] link, used as a stub title when the id is not in the data. */
    private function linkText(string $content, string $type, int $id): ?string
    {
        if (preg_match('/\[\[\s*' . $type . '\s*:\s*' . $id . '\s*\|((?:\\\\.|[^\]\\\\])+)\]\]/i', $content, $m)) {
            return trim(preg_replace('/\\\\(.)/', '$1', $m[1]));
        }

        return null;
    }
}
