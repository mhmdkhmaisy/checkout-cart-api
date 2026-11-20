<?php

namespace App\Services\Wiki;

use App\Models\User;
use App\Models\WikiImport;
use App\Models\WikiItem;
use App\Models\WikiNpc;
use App\Models\WikiPage;
use App\Models\WikiSlug;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Keeping pages in step with the game data (plan phase 4): what each page refers to, the review queue
 * (/wiki/manage/review), titles that follow the game's names, and stub pages when an import is published.
 */
class WikiUpkeep
{
    public function __construct(private WikiPages $pages)
    {
    }

    /**
     * The NPC and item ids and the page titles a page's text uses: [[npc:1]], [[item:2|x]], [[Title]] and
     * {{block npc=1 item=2}}. Same patterns as WikiMarkup.
     *
     * @return array{npc: int[], item: int[], titles: string[]}
     */
    public static function references(string $content): array
    {
        $refs = ['npc' => [], 'item' => [], 'titles' => []];

        preg_match_all('/\[\[([^\]|]+)(?:\|(?:\\\\.|[^\]\\\\])+)?\]\]/', $content, $m);
        foreach ($m[1] as $target) {
            $target = trim($target);
            if (preg_match('/^(npc|item)\s*:\s*(\d+)$/i', $target, $s)) {
                $refs[strtolower($s[1])][] = (int) $s[2];
            } elseif ($target !== '') {
                $refs['titles'][] = $target;
            }
        }

        preg_match_all('/^\s*\{\{\s*[a-z]+((?:\s+[a-z]+\s*=\s*[^\s}]+)*)\s*\}\}\s*$/im', $content, $b);
        foreach ($b[1] as $args) {
            preg_match_all('/\b(npc|item)\s*=\s*(\d+)\b/i', $args, $pairs, PREG_SET_ORDER);
            foreach ($pairs as $p) {
                $refs[strtolower($p[1])][] = (int) $p[2];
            }
            // {{recipe make=.. needs=1x2,3 mark=..}}: every id is an item
            preg_match_all('/\b(make|needs|mark)\s*=\s*([\dx,]+)/i', $args, $recipe, PREG_SET_ORDER);
            foreach ($recipe as $r) {
                foreach (explode(',', $r[2]) as $part) {
                    if (preg_match('/^(\d+)/', $part, $id)) {
                        $refs['item'][] = (int) $id[1];
                    }
                }
            }
        }

        return [
            'npc' => array_values(array_unique($refs['npc'])),
            'item' => array_values(array_unique($refs['item'])),
            'titles' => array_values(array_unique($refs['titles'])),
        ];
    }

    /**
     * Everything an editor should look at:
     *  - gone: pages whose NPC/item, or an id their text uses, is not in the published import
     *  - wanted: [[links]] to pages that don't exist (red links), grouped by target
     *  - renamed: NPC/item pages with their own title that differs from the game's current name
     *  - drafts: unpublished pages (stubs from imports have no text yet)
     */
    public function queue(?int $importId): array
    {
        $pages = WikiPage::orderBy('title')->get(['id', 'slug', 'title', 'type', 'subject_id', 'title_from_data', 'status', 'content', 'updated_at']);

        $refs = [];
        $ids = ['npc' => [], 'item' => []];
        foreach ($pages as $page) {
            $r = self::references((string) $page->content);
            if ($page->type !== 'article' && $page->subject_id) {
                $ids[$page->type][] = (int) $page->subject_id;
            }
            $ids['npc'] = array_merge($ids['npc'], $r['npc']);
            $ids['item'] = array_merge($ids['item'], $r['item']);
            $refs[$page->id] = $r;
        }
        $names = $importId ? $this->names($importId, $ids['npc'], $ids['item']) : ['npc' => [], 'item' => []];

        // Link targets resolve by title (any case), by slug, or by an old slug, as in WikiMarkup.
        $known = [];
        foreach ($pages as $page) {
            $known[mb_strtolower($page->title)] = true;
            $known[$page->slug] = true;
        }
        foreach (WikiSlug::pluck('slug') as $slug) {
            $known[$slug] = true;
        }

        $gone = [];
        $wanted = [];
        $renamed = [];
        foreach ($pages as $page) {
            $r = $refs[$page->id];

            if ($importId) {
                $missing = [];
                $subjectGone = false;
                if ($page->type !== 'article' && $page->subject_id && !isset($names[$page->type][(int) $page->subject_id])) {
                    $subjectGone = true;
                }
                foreach (['npc' => 'NPC', 'item' => 'Item'] as $type => $label) {
                    foreach ($r[$type] as $id) {
                        if (!isset($names[$type][$id])) {
                            $missing[] = "$label $id";
                        }
                    }
                }
                if ($subjectGone || $missing) {
                    $gone[] = ['page' => $page, 'subjectGone' => $subjectGone, 'ids' => $missing];
                }

                if ($page->type !== 'article' && !$page->title_from_data && ($name = $names[$page->type][(int) $page->subject_id] ?? null) !== null
                    && $name !== $page->title) {
                    $renamed[] = ['page' => $page, 'name' => $name];
                }
            }

            foreach ($r['titles'] as $target) {
                if (!isset($known[mb_strtolower($target)]) && !isset($known[Str::slug($target)])) {
                    $key = mb_strtolower($target);
                    $wanted[$key] ??= ['title' => $target, 'pages' => []];
                    $wanted[$key]['pages'][] = $page;
                }
            }
        }
        uasort($wanted, fn ($a, $b) => count($b['pages']) <=> count($a['pages']) ?: strcasecmp($a['title'], $b['title']));

        return [
            'gone' => $gone,
            'wanted' => array_values($wanted),
            'renamed' => $renamed,
            'drafts' => $pages->where('status', 'draft')->sortByDesc('updated_at')->values(),
        ];
    }

    /**
     * Pages that use any of these ids (as their subject or in their text): shown before publishing an import
     * that removes them.
     *
     * @return Collection<int, array{page: WikiPage, ids: string[]}>
     */
    public function pagesUsing(array $npcIds, array $itemIds): Collection
    {
        $npcIds = array_flip(array_map('intval', $npcIds));
        $itemIds = array_flip(array_map('intval', $itemIds));
        if (!$npcIds && !$itemIds) {
            return collect();
        }

        $out = collect();
        foreach (WikiPage::orderBy('title')->cursor() as $page) {
            $r = self::references((string) $page->content);
            if ($page->type !== 'article' && $page->subject_id) {
                $r[$page->type][] = (int) $page->subject_id;
            }
            $hits = [];
            foreach (array_unique($r['npc']) as $id) {
                if (isset($npcIds[$id])) {
                    $hits[] = "NPC $id";
                }
            }
            foreach (array_unique($r['item']) as $id) {
                if (isset($itemIds[$id])) {
                    $hits[] = "Item $id";
                }
            }
            if ($hits) {
                $out->push(['page' => $page, 'ids' => $hits]);
            }
        }

        return $out;
    }

    /**
     * NPC/item pages whose title follows the game data (title_from_data) take the import's current name. The slug
     * follows too when it was made from the old title; the old slug keeps redirecting (wiki_slugs).
     *
     * @return int pages renamed
     */
    public function followRenames(WikiImport $import, ?User $by): int
    {
        $pages = WikiPage::whereIn('type', ['npc', 'item'])->where('title_from_data', true)->whereNotNull('subject_id')->get();
        if ($pages->isEmpty()) {
            return 0;
        }

        $names = $this->names(
            $import->id,
            $pages->where('type', 'npc')->pluck('subject_id')->all(),
            $pages->where('type', 'item')->pluck('subject_id')->all(),
        );

        $renamed = 0;
        foreach ($pages as $page) {
            $name = $names[$page->type][(int) $page->subject_id] ?? null;
            if ($name === null || $name === '' || $name === $page->title) {
                continue;
            }
            $this->pages->save($page, [
                'title' => $name,
                'slug' => $page->slug === Str::slug($page->title) ? Str::slug($name) : $page->slug,
                'title_from_data' => true,
                'summary' => $page->summary,
                'content' => $page->content,
                'category_id' => $page->category_id,
                'status' => $page->status,
                'note' => "Game name changed in data import #{$import->id}: {$page->title} → {$name}",
            ], $by);
            $renamed++;
        }

        return $renamed;
    }

    /**
     * NPCs and items that $import adds compared with $previousId and that have no page yet (deleted pages count,
     * so a deleted page is not recreated). Items only when they are equipment or dropped by an NPC: a full export
     * has many minor items.
     *
     * @return array{npc: array<int,string>, item: array<int,string>} id => name
     */
    public function stubCandidates(WikiImport $import, ?int $previousId): array
    {
        $npcs = WikiNpc::where('import_id', $import->id)
            ->when($previousId, fn ($q) => $q->whereNotIn('npc_id', WikiNpc::where('import_id', $previousId)->select('npc_id')))
            ->whereNotIn('npc_id', WikiPage::withTrashed()->where('type', 'npc')->whereNotNull('subject_id')->select('subject_id'))
            ->orderBy('name')
            ->pluck('name', 'npc_id');

        $items = WikiItem::where('import_id', $import->id)
            ->where(fn ($q) => $q->whereNotNull('slot')->orWhereIn('item_id', DB::table('wiki_drops')->where('import_id', $import->id)->select('item_id')))
            ->when($previousId, fn ($q) => $q->whereNotIn('item_id', WikiItem::where('import_id', $previousId)->select('item_id')))
            ->whereNotIn('item_id', WikiPage::withTrashed()->where('type', 'item')->whereNotNull('subject_id')->select('subject_id'))
            ->orderBy('name')
            ->pluck('name', 'item_id');

        return ['npc' => $npcs->all(), 'item' => $items->all()];
    }

    /** Creates the stub candidates as draft pages with no text (they show the data blocks only). */
    public function createStubs(WikiImport $import, ?int $previousId, ?User $by): int
    {
        $created = 0;
        foreach ($this->stubCandidates($import, $previousId) as $type => $list) {
            foreach ($list as $id => $name) {
                $this->pages->save(null, [
                    'type' => $type,
                    'subject_id' => (int) $id,
                    'title' => $name !== '' ? $name : ucfirst($type) . " $id",
                    'slug' => Str::slug($name),
                    'title_from_data' => true,
                    'content' => '',
                    'status' => 'draft',
                    'note' => "Stub from data import #{$import->id}",
                ], $by);
                $created++;
            }
        }

        return $created;
    }

    /** @return array{npc: array<int,string>, item: array<int,string>} names in the import, by id */
    private function names(int $importId, array $npcIds, array $itemIds): array
    {
        $out = ['npc' => [], 'item' => []];
        foreach (array_chunk(array_values(array_unique(array_map('intval', $npcIds))), 1000) as $chunk) {
            $out['npc'] += WikiNpc::where('import_id', $importId)->whereIn('npc_id', $chunk)->pluck('name', 'npc_id')->all();
        }
        foreach (array_chunk(array_values(array_unique(array_map('intval', $itemIds))), 1000) as $chunk) {
            $out['item'] += WikiItem::where('import_id', $importId)->whereIn('item_id', $chunk)->pluck('name', 'item_id')->all();
        }

        return $out;
    }
}
