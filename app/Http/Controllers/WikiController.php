<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Models\WikiCategory;
use App\Models\WikiItem;
use App\Models\WikiNpc;
use App\Models\WikiPage;
use App\Models\WikiSlug;
use App\Services\Wiki\WikiData;
use App\Services\Wiki\WikiMarkup;
use Illuminate\Http\Request;

/**
 * The wiki's read side: main page, search, NPC/item data pages, written pages, categories, random page. Private
 * until launch (wiki.access). One set of views (wiki/*, all extending wiki/layout) serves both designs.
 */
class WikiController extends Controller
{
    public const CATEGORIES = [
        'BOSSES' => 'Bosses',
        'GROUP_BOSSES' => 'Group bosses',
        'GLOBAL' => 'Global bosses',
        'ELITE' => 'Elite zones',
        'ZONES' => 'Zones',
        'MONSTERS' => 'Monsters',
        'SHOPKEEPERS' => 'Shopkeepers',
    ];

    public function __construct(private WikiData $data)
    {
    }

    public function index()
    {
        $import = $this->data->import();
        $groups = collect();

        if ($import) {
            // Shopkeepers aren't monsters: they have their own list, not a group on the main page.
            $npcs = WikiNpc::where('import_id', $import->id)->whereNotIn('npc_id', $this->data->hiddenIds('npc'))->where(fn ($q) => $q->whereNull('category')->orWhere('category', '!=', 'SHOPKEEPERS'))->orderBy('name')->get(['npc_id', 'name', 'combat', 'category', 'slayer_level', 'slayer_task']);
            $groups = $npcs->groupBy(fn ($n) => $n->category ?? 'OTHER')
                ->sortBy(fn ($list, $key) => array_search($key, array_keys(self::CATEGORIES), true) === false ? 99 : array_search($key, array_keys(self::CATEGORIES), true));
        }

        $pages = $this->visiblePages();

        return view('wiki.index', [
            'import' => $import,
            'groups' => $groups,
            'categoryLabels' => self::CATEGORIES + ['OTHER' => 'Other NPCs'],
            'categories' => WikiCategory::ordered()->get()->map(function ($c) use ($pages) {
                $c->setRelation('listed', (clone $pages)->where('category_id', $c->id)->orderBy('title')->limit(12)->get());
                $c->total = (clone $pages)->where('category_id', $c->id)->count();

                return $c;
            })->filter(fn ($c) => $c->total > 0),
            'recent' => (clone $pages)->orderByDesc('updated_at')->limit(8)->get(),
            'pageCount' => (clone $pages)->count(),
        ]);
    }

    public function search(Request $request)
    {
        $q = trim((string) $request->query('q', ''));
        $npcs = collect();
        $items = collect();
        $pages = collect();

        if (mb_strlen($q) >= 2) {
            $like = '%' . addcslashes($q, '%_\\') . '%';
            $pages = $this->visiblePages()
                ->where(fn ($w) => $w->where('title', 'like', $like)->orWhere('summary', 'like', $like))
                ->orderByRaw('title = ? desc', [$q])->orderBy('title')->limit(30)->get();
        }

        if ($this->data->importId() && mb_strlen($q) >= 2) {
            $like = '%' . addcslashes($q, '%_\\') . '%';
            $npcs = WikiNpc::where('import_id', $this->data->importId())
                ->whereNotIn('npc_id', $this->data->hiddenIds('npc'))
                ->where(fn ($w) => $w->where('name', 'like', $like)->orWhere('npc_id', ctype_digit($q) ? (int) $q : -1))
                ->orderByRaw('name = ? desc', [$q])->orderBy('name')->limit(50)->get();
            $items = WikiItem::where('import_id', $this->data->importId())
                ->whereNotIn('item_id', $this->data->hiddenIds('item'))
                ->where(fn ($w) => $w->where('name', 'like', $like)->orWhere('item_id', ctype_digit($q) ? (int) $q : -1))
                ->orderByRaw('name = ? desc', [$q])->orderBy('name')->limit(50)->get();
        }

        // A page titled exactly as typed, or a single hit, opens directly.
        $exact = $pages->first(fn ($p) => mb_strtolower($p->title) === mb_strtolower($q));
        if ($exact) {
            return redirect($exact->url());
        }
        if ($npcs->count() + $items->count() + $pages->count() === 1) {
            return match (true) {
                $pages->count() === 1 => redirect($pages->first()->url()),
                $npcs->count() === 1 => redirect()->route('wiki.npc', $npcs->first()->npc_id),
                default => redirect()->route('wiki.item', $items->first()->item_id),
            };
        }

        return view('wiki.search', [
            'import' => $this->data->import(),
            'q' => $q,
            'npcs' => $npcs,
            'items' => $items,
            'pages' => $pages,
        ]);
    }

    public function npc(int $id)
    {
        if ($page = $this->pageFor('npc', $id)) {
            return redirect($page->url());
        }

        $npc = $this->data->npc($id);
        if (!$npc || $this->hiddenFromVisitor('npc', $id)) {
            return $this->missing('NPC', $id);
        }

        $table = $npc->drop_table_key ? $this->data->dropTable($npc->drop_table_key) : null;
        $drops = $this->data->dropsFor($npc);

        return view('wiki.npc', [
            'import' => $this->data->import(),
            'npc' => $npc,
            'table' => $table,
            'drops' => $drops,
            'items' => $this->data->items($drops->pluck('item_id')->all()),
            'categoryLabel' => self::CATEGORIES[$npc->category] ?? null,
            'hidden' => $this->data->isHidden('npc', $id),
        ]);
    }

    public function item(int $id)
    {
        if ($page = $this->pageFor('item', $id)) {
            return redirect($page->url());
        }

        $item = $this->data->item($id);
        if (!$item || $this->hiddenFromVisitor('item', $id)) {
            return $this->missing('item', $id);
        }

        return view('wiki.item', [
            'import' => $this->data->import(),
            'item' => $item,
            'droppedBy' => $this->data->droppedBy($id),
            'hidden' => $this->data->isHidden('item', $id),
        ]);
    }

    /** /wiki/{slug}: a written page. NPC and item pages also get their infobox and table unless placed by hand. */
    public function page(Request $request, string $slug, WikiMarkup $markup)
    {
        $page = WikiPage::with(['category', 'editor'])->where('slug', $slug)->first();
        if (!$page) {
            $old = WikiSlug::where('slug', $slug)->first();
            $moved = $old ? WikiPage::find($old->page_id) : null;
            abort_unless($moved, 404);

            return redirect($moved->url(), 301);
        }
        abort_unless($page->isPublished() || $this->canEdit($request->user()), 404);
        abort_if($page->type !== 'article' && $this->hiddenFromVisitor($page->type, (int) $page->subject_id), 404);

        $rendered = $markup->render($page->content);
        $placed = $rendered['placed'];
        $subject = null;
        $defaults = ['side' => null, 'main' => []];

        if ($page->type === 'npc') {
            $subject = $this->data->npc((int) $page->subject_id);
            if ($subject) {
                $key = 'npc:' . $subject->npc_id;
                $drops = $this->data->dropsFor($subject);
                $vars = [
                    'npc' => $subject,
                    'categoryLabel' => self::CATEGORIES[$subject->category] ?? null,
                    'table' => $subject->drop_table_key ? $this->data->dropTable($subject->drop_table_key) : null,
                    'drops' => $drops,
                    'items' => $this->data->items($drops->pluck('item_id')->all()),
                ];
                $defaults['side'] = isset($placed["infobox:$key"]) ? null : view('wiki.blocks.npc-infobox', $vars)->render();
                if (!isset($placed["drops:$key"]) && !($subject->category === 'SHOPKEEPERS' && $drops->isEmpty())) {
                    $defaults['main'][] = view('wiki.blocks.drops', $vars)->render();
                }
            }
        } elseif ($page->type === 'item') {
            $subject = $this->data->item((int) $page->subject_id);
            if ($subject) {
                $key = 'item:' . $subject->item_id;
                $defaults['side'] = isset($placed["infobox:$key"]) ? null : view('wiki.blocks.item-infobox', ['item' => $subject])->render();
                if (!isset($placed["stats:$key"])) {
                    $defaults['main'][] = view('wiki.blocks.stats', ['item' => $subject])->render();
                }
                if (!isset($placed["droppedby:$key"])) {
                    // A written page says where the item comes from, so skip an empty "No monster drops this item".
                    $droppedBy = $this->data->droppedBy($subject->item_id);
                    if ($droppedBy->isNotEmpty() || trim((string) $page->content) === '') {
                        $defaults['main'][] = view('wiki.blocks.dropped-by', ['item' => $subject, 'droppedBy' => $droppedBy])->render();
                    }
                }
            }
        }

        return view('wiki.page', [
            'import' => $this->data->import(),
            'page' => $page,
            'title' => $page->title_from_data && $subject ? $subject->name : $page->title,
            'subject' => $subject,
            'subjectGone' => $page->type !== 'article' && !$subject && $this->data->importId(),
            'rendered' => $rendered,
            'defaults' => $defaults,
            'canEdit' => $this->canEdit($request->user()),
            'hidden' => $page->type !== 'article' && $this->data->isHidden($page->type, (int) $page->subject_id),
        ]);
    }

    /** /wiki/random: a random published page or monster (pages and monsters equally likely each). */
    public function random()
    {
        $pages = $this->withoutHidden(WikiPage::published());
        $pageCount = (clone $pages)->count();
        $npcs = WikiNpc::where('import_id', $this->data->importId())->whereNotIn('npc_id', $this->data->hiddenIds('npc'));
        $npcCount = $this->data->importId() ? (clone $npcs)->count() : 0;
        if ($pageCount + $npcCount === 0) {
            return redirect()->route('wiki.index');
        }

        $pick = random_int(0, $pageCount + $npcCount - 1);
        if ($pick < $pageCount) {
            return redirect((clone $pages)->orderBy('id')->skip($pick)->first()->url());
        }
        $npc = $npcs->orderBy('id')->skip($pick - $pageCount)->first();

        return redirect()->route('wiki.npc', $npc->npc_id);
    }

    public function category(string $slug)
    {
        $category = WikiCategory::where('slug', $slug)->firstOrFail();
        $pages = $this->visiblePages()->where('category_id', $category->id)->orderBy('title')->get();

        return view('wiki.category', [
            'import' => $this->data->import(),
            'category' => $category,
            'pages' => $pages,
        ]);
    }

    /** Pages the current visitor may see: everything for editors, published pages for everyone else. */
    private function visiblePages()
    {
        return $this->withoutHidden(WikiPage::query()->when(!$this->canEdit(request()->user()), fn ($q) => $q->published()));
    }

    /** Leaves out the pages about NPCs and items hidden from the wiki (they only appear in /wiki/manage/hidden). */
    private function withoutHidden($query)
    {
        foreach (['npc', 'item'] as $type) {
            if ($ids = $this->data->hiddenIds($type)) {
                $query->whereNot(fn ($q) => $q->where('type', $type)->whereIn('subject_id', $ids));
            }
        }

        return $query;
    }

    /** A hidden NPC or item is 404 for readers; editors still open it (with a notice and a "Show" button). */
    private function hiddenFromVisitor(string $type, int $id): bool
    {
        return $this->data->isHidden($type, $id) && !$this->canEdit(request()->user());
    }

    /** The page written about an NPC or item, if the visitor may see it. */
    private function pageFor(string $type, int $id): ?WikiPage
    {
        $page = WikiPage::forSubject($type, $id);

        return $page && ($page->isPublished() || $this->canEdit(request()->user())) ? $page : null;
    }

    private function canEdit(?User $user): bool
    {
        return $user instanceof User && $user->canEditWiki();
    }

    /** 404 with a wiki page: "not in the published data" (or nothing published yet). */
    private function missing(string $kind, int $id)
    {
        return response()->view('wiki.missing', [
            'import' => $this->data->import(),
            'kind' => $kind,
            'id' => $id,
        ], 404);
    }
}
