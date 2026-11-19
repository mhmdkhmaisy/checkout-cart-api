<?php

namespace App\Http\Controllers;

use App\Models\WikiCategory;
use App\Models\WikiItem;
use App\Models\WikiNpc;
use App\Models\WikiPage;
use App\Models\WikiPageRevision;
use App\Models\WikiSlug;
use App\Services\Wiki\LineDiff;
use App\Services\Wiki\WikiData;
use App\Services\Wiki\WikiEditConflict;
use App\Services\Wiki\WikiMarkup;
use App\Services\Wiki\WikiPages;
use App\Services\Wiki\WikiUpkeep;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/**
 * /wiki/manage: writing the wiki (owners and wiki editors, middleware wiki.edit). Pages, previews, lookups for the
 * editor, image uploads, history, restore and recent changes. Deleting a page is owner-only.
 */
class WikiManageController extends Controller
{
    public function __construct(private WikiData $data, private WikiPages $pages)
    {
    }

    public function index(Request $request)
    {
        $q = trim((string) $request->query('q', ''));
        $status = $request->query('status');
        $type = $request->query('type');

        $pages = WikiPage::with(['category', 'editor'])
            ->when($q !== '', fn ($w) => $w->where(fn ($x) => $x->where('title', 'like', '%' . addcslashes($q, '%_\\') . '%')->orWhere('slug', 'like', '%' . addcslashes(Str::slug($q), '%_\\') . '%')))
            ->when(in_array($status, ['draft', 'published'], true), fn ($w) => $w->where('status', $status))
            ->when(in_array($type, WikiPage::TYPES, true), fn ($w) => $w->where('type', $type))
            ->orderByDesc('updated_at')
            ->paginate(30)
            ->withQueryString();

        return view('wiki.manage.index', [
            'pages' => $pages,
            'q' => $q,
            'status' => $status,
            'type' => $type,
            'counts' => WikiPage::selectRaw('status, count(*) as n')->groupBy('status')->pluck('n', 'status'),
        ]);
    }

    public function create(Request $request)
    {
        $type = in_array($request->query('type'), ['npc', 'item'], true) ? $request->query('type') : 'article';
        $subjectId = $type !== 'article' ? (int) $request->query('subject') : null;
        $title = trim((string) $request->query('title', ''));
        $content = '';
        $subject = null;

        if ($type !== 'article') {
            if ($existing = WikiPage::withTrashed()->where('type', $type)->where('subject_id', $subjectId)->first()) {
                return $existing->trashed()
                    ? back()->with('error', 'That ' . $type . ' already had a page, which was deleted. Ask an owner to restore it.')
                    : redirect()->route('wiki.manage.pages.edit', $existing)->with('info', 'This ' . $type . ' already has a page.');
            }
            $subject = $type === 'npc' ? $this->data->npc($subjectId) : $this->data->item($subjectId);
            $title = $subject?->name ?? ucfirst($type) . ' ' . $subjectId;
            $content = $type === 'npc'
                ? "Write about {$title} here: where to find it, how to fight it, what it is worth killing for.\n\n## Location\n\n## Strategy\n"
                : "Write about {$title} here: how to get it and what it is used for.\n\n## How to get it\n\n## Uses\n";
        }

        $page = new WikiPage([
            'type' => $type,
            'subject_id' => $subjectId,
            'title' => $title,
            'title_from_data' => $type !== 'article',
            'content' => $content,
            'status' => 'draft',
        ]);

        return view('wiki.manage.edit', $this->editorData($page, null, $subject));
    }

    public function store(Request $request)
    {
        $data = $this->validated($request, null);

        if ($data['type'] !== 'article') {
            if (WikiPage::withTrashed()->where('type', $data['type'])->where('subject_id', $data['subject_id'])->exists()) {
                return back()->withInput()->with('error', 'This ' . $data['type'] . ' already has a page.');
            }
            if ($data['title_from_data']) {
                $subject = $data['type'] === 'npc' ? $this->data->npc($data['subject_id']) : $this->data->item($data['subject_id']);
                $data['title'] = $subject?->name ?? $data['title'];
            }
        }

        $page = $this->pages->save(null, $data, $request->user());
        Log::info('Wiki page created', ['page' => $page->id, 'slug' => $page->slug, 'by' => $request->user()->username]);

        return redirect()->route('wiki.page', $page->slug)->with('success', 'Page created' . ($page->isPublished() ? ' and published.' : ' as a draft.'));
    }

    public function edit(WikiPage $page)
    {
        $subject = match ($page->type) {
            'npc' => $this->data->npc((int) $page->subject_id),
            'item' => $this->data->item((int) $page->subject_id),
            default => null,
        };

        return view('wiki.manage.edit', $this->editorData($page, $page->revisions()->value('id'), $subject));
    }

    public function update(Request $request, WikiPage $page)
    {
        $data = $this->validated($request, $page);
        $data['type'] = $page->type;

        if ($page->type !== 'article' && $data['title_from_data']) {
            $subject = $page->type === 'npc' ? $this->data->npc((int) $page->subject_id) : $this->data->item((int) $page->subject_id);
            $data['title'] = $subject?->name ?? $data['title'];
        }

        try {
            $page = $this->pages->save($page, $data, $request->user(), $request->integer('base_revision_id') ?: null);
        } catch (WikiEditConflict $e) {
            return back()->withInput()->with('error', $e->getMessage() . ' Your text is still below: copy it, open the page again, and add your changes to the new version.');
        }

        return redirect()->route('wiki.page', $page->slug)->with('success', 'Saved.');
    }

    public function destroy(Request $request, WikiPage $page)
    {
        abort_unless($request->user()->isOwner(), 403, 'Only owners can delete wiki pages.');
        $page->delete();
        Log::info('Wiki page deleted', ['page' => $page->id, 'slug' => $page->slug, 'by' => $request->user()->username]);

        return redirect()->route('wiki.manage.index')->with('success', "Deleted \"{$page->title}\". Its history is kept.");
    }

    public function history(WikiPage $page)
    {
        $revisions = $page->revisions()->with('user')->paginate(30);

        return view('wiki.manage.history', compact('page', 'revisions'));
    }

    public function revision(WikiPage $page, WikiPageRevision $revision, WikiMarkup $markup)
    {
        abort_unless($revision->page_id === $page->id, 404);
        $previous = WikiPageRevision::where('page_id', $page->id)->where('id', '<', $revision->id)->orderByDesc('id')->first();
        $diff = LineDiff::lines($previous?->content ?? '', $revision->content);

        return view('wiki.manage.revision', [
            'page' => $page,
            'revision' => $revision->load('user'),
            'previous' => $previous,
            'diff' => $diff === null ? null : LineDiff::compact($diff),
            'rendered' => $markup->render($revision->content),
            'isLatest' => $page->revisions()->value('id') === $revision->id,
        ]);
    }

    public function restore(Request $request, WikiPage $page, WikiPageRevision $revision)
    {
        abort_unless($revision->page_id === $page->id, 404);
        $this->pages->restore($page, $revision, $request->user());

        return redirect()->route('wiki.manage.pages.history', $page)->with('success', "Restored revision #{$revision->id} as the newest version.");
    }

    public function changes()
    {
        $revisions = WikiPageRevision::with(['user', 'page'])->orderByDesc('id')->paginate(50);

        return view('wiki.manage.changes', compact('revisions'));
    }

    /** Pages to look at: ids no longer in the game data, red links, renamed subjects, drafts and stubs. */
    public function review(WikiUpkeep $upkeep)
    {
        return view('wiki.manage.review', [
            'import' => $this->data->import(),
            'queue' => $upkeep->queue($this->data->importId()),
        ]);
    }

    public function preview(Request $request, WikiMarkup $markup): JsonResponse
    {
        $request->validate(['content' => 'nullable|string|max:200000']);
        $result = $markup->render((string) $request->input('content', ''));

        return response()->json(['html' => $result['html'], 'missing' => $result['missing']]);
    }

    /**
     * For the visual editor: which [[link]] targets have a page (else they show red) and the game names of
     * npc:/item: targets. Same lookup rules as WikiMarkup (title in any case, slug, old slug).
     */
    public function resolve(Request $request): JsonResponse
    {
        $request->validate(['targets' => 'array|max:300', 'targets.*' => 'string|max:200']);
        $titles = [];
        $ids = ['npc' => [], 'item' => []];
        foreach (array_unique((array) $request->input('targets', [])) as $target) {
            $t = trim((string) $target);
            if ($t === '') {
                continue;
            }
            if (preg_match('/^(npc|item)\s*:\s*(\d+)$/i', $t, $m)) {
                $ids[strtolower($m[1])][$target] = (int) $m[2];
            } else {
                $titles[$target] = $t;
            }
        }

        $pages = [];
        if ($titles) {
            $slugs = array_map(fn ($t) => Str::slug($t), $titles);
            $byKey = [];
            foreach (WikiPage::whereIn('title', array_values($titles))->orWhereIn('slug', array_values($slugs))->get(['title', 'slug', 'status']) as $p) {
                $byKey[mb_strtolower($p->title)] = $p;
                $byKey[$p->slug] = $p;
            }
            $old = WikiSlug::whereIn('slug', array_values($slugs))->pluck('slug')->flip();
            foreach ($titles as $target => $t) {
                $p = $byKey[mb_strtolower($t)] ?? $byKey[$slugs[$target]] ?? null;
                $pages[$target] = ['exists' => $p !== null || isset($old[$slugs[$target]]), 'draft' => $p !== null && $p->status !== 'published'];
            }
        }

        $names = [];
        $importId = $this->data->importId();
        foreach ($ids as $type => $map) {
            if (!$map) {
                continue;
            }
            $rows = !$importId ? collect() : ($type === 'npc'
                ? WikiNpc::where('import_id', $importId)->whereIn('npc_id', array_values($map))->pluck('name', 'npc_id')
                : WikiItem::where('import_id', $importId)->whereIn('item_id', array_values($map))->pluck('name', 'item_id'));
            foreach ($map as $target => $id) {
                $names[$target] = $rows[$id] ?? null;
            }
        }

        return response()->json(['pages' => (object) $pages, 'names' => (object) $names]);
    }

    /** Search for the editor's pickers: NPCs, items and pages. */
    public function lookup(Request $request): JsonResponse
    {
        $q = trim((string) $request->query('q', ''));
        if (mb_strlen($q) < 2) {
            return response()->json(['npcs' => [], 'items' => [], 'pages' => []]);
        }
        $like = '%' . addcslashes($q, '%_\\') . '%';
        $id = ctype_digit($q) ? (int) $q : -1;
        $importId = $this->data->importId();

        return response()->json([
            'npcs' => $importId ? WikiNpc::where('import_id', $importId)->where(fn ($w) => $w->where('name', 'like', $like)->orWhere('npc_id', $id))
                ->orderBy('name')->limit(10)->get(['npc_id', 'name', 'combat'])->map(fn ($n) => ['id' => $n->npc_id, 'name' => $n->name, 'detail' => 'lvl ' . $n->combat]) : [],
            'items' => $importId ? WikiItem::where('import_id', $importId)->where(fn ($w) => $w->where('name', 'like', $like)->orWhere('item_id', $id))
                ->orderBy('name')->limit(10)->get(['item_id', 'name', 'slot'])->map(fn ($i) => ['id' => $i->item_id, 'name' => $i->name, 'detail' => $i->slot ? strtolower($i->slot) : '']) : [],
            'pages' => WikiPage::where('title', 'like', $like)->orderBy('title')->limit(10)->get(['title', 'slug', 'status'])
                ->map(fn ($p) => ['title' => $p->title, 'slug' => $p->slug, 'draft' => $p->status !== 'published']),
        ]);
    }

    public function upload(Request $request): JsonResponse
    {
        $request->validate(['image' => 'required|file|image|mimes:jpeg,png,gif,webp|max:4096']);
        $file = $request->file('image');
        $ext = match ($file->getMimeType()) {
            'image/jpeg' => 'jpg', 'image/png' => 'png', 'image/gif' => 'gif', 'image/webp' => 'webp',
            default => null,
        };
        if (!$ext) {
            return response()->json(['message' => 'Only JPG, PNG, GIF or WebP images.'], 422);
        }

        $dir = 'assets/wiki-uploads/' . now()->format('Y/m');
        $name = Str::random(20) . '.' . $ext;
        $file->move(public_path($dir), $name);
        $url = '/' . $dir . '/' . $name;
        Log::info('Wiki image uploaded', ['url' => $url, 'by' => $request->user()->username]);

        $caption = Str::limit(pathinfo($file->getClientOriginalName(), PATHINFO_FILENAME), 60, '');

        return response()->json(['url' => $url, 'markup' => '![' . str_replace([']', '['], '', $caption) . '](' . $url . ')']);
    }

    private function validated(Request $request, ?WikiPage $page): array
    {
        $data = $request->validate([
            'title' => 'required|string|max:150',
            'slug' => ['nullable', 'string', 'max:150', 'regex:/^[a-z0-9]+(?:-[a-z0-9]+)*$/'],
            'type' => [$page ? 'prohibited' : 'required', Rule::in(WikiPage::TYPES)],
            'subject_id' => [$page ? 'prohibited' : 'required_unless:type,article', 'nullable', 'integer', 'min:0'],
            'title_from_data' => 'nullable|boolean',
            'summary' => 'nullable|string|max:255',
            'content' => 'required|string|max:200000',
            'category_id' => 'nullable|integer|exists:wiki_categories,id',
            'status' => ['required', Rule::in(['draft', 'published'])],
            'note' => 'nullable|string|max:255',
        ], [
            'slug.regex' => 'The address may only use lowercase letters, numbers and single dashes.',
        ]);

        // Strip control characters other than tab and newline from the text.
        $data['content'] = preg_replace('/[^\P{C}\t\n\r]/u', '', $data['content']);
        $data['title_from_data'] = (bool) ($data['title_from_data'] ?? false);
        if (!$page && $data['type'] === 'article') {
            $data['subject_id'] = null;
            $data['title_from_data'] = false;
        }

        return $data;
    }

    private function editorData(WikiPage $page, ?int $baseRevisionId, $subject): array
    {
        return [
            'page' => $page,
            'baseRevisionId' => $baseRevisionId,
            'subject' => $subject,
            'categories' => WikiCategory::ordered()->get(),
        ];
    }
}
