<?php

namespace App\Http\Controllers;

use App\Models\WikiHiddenSubject;
use App\Models\WikiItem;
use App\Models\WikiNpc;
use App\Models\WikiPage;
use App\Services\Wiki\WikiData;
use Illuminate\Http\Request;

/**
 * Hiding NPCs and items from the wiki (owners and wiki editors). A hidden id leaves lists, search, "Dropped by"
 * tables, the main page and random, and its page is 404 for readers. Kept by game id, so it holds through every
 * import. The "Hide" / "Show" button sits on each NPC and item page; /wiki/manage/hidden lists them all and
 * hides many ids at once.
 */
class WikiHiddenController extends Controller
{
    public function __construct(private WikiData $data)
    {
    }

    public function index()
    {
        $hidden = WikiHiddenSubject::with('user')->orderBy('type')->orderBy('subject_id')->get();
        $importId = $this->data->importId();
        $names = ['npc' => [], 'item' => []];
        if ($importId) {
            $names['npc'] = WikiNpc::where('import_id', $importId)->whereIn('npc_id', $hidden->where('type', 'npc')->pluck('subject_id'))->pluck('name', 'npc_id')->all();
            $names['item'] = WikiItem::where('import_id', $importId)->whereIn('item_id', $hidden->where('type', 'item')->pluck('subject_id'))->pluck('name', 'item_id')->all();
        }
        $pages = WikiPage::whereIn('type', ['npc', 'item'])->whereIn('subject_id', $hidden->pluck('subject_id'))->get()
            ->keyBy(fn ($p) => $p->type . ':' . $p->subject_id);

        return view('wiki.manage.hidden', compact('hidden', 'names', 'pages'));
    }

    /** Hide one id (button on its page) or many (the form on /wiki/manage/hidden: "123 456" or "item 123" lines). */
    public function store(Request $request)
    {
        $data = $request->validate([
            'type' => 'required|in:npc,item',
            'ids' => 'required|string|max:20000',
        ]);
        // "# notes" are ignored, so "item 2437  # Super attack (4)" doesn't also hide item 4.
        $text = implode("\n", array_map(fn ($line) => explode('#', $line, 2)[0], preg_split('/\R/', $data['ids'])));
        preg_match_all('/\d+/', $text, $m);
        $ids = array_values(array_unique(array_map('intval', $m[0])));
        if (!$ids) {
            return back()->with('error', 'No ids given.');
        }
        foreach ($ids as $id) {
            WikiHiddenSubject::firstOrCreate(['type' => $data['type'], 'subject_id' => $id], ['hidden_by' => $request->user()->id]);
        }
        $this->data->forgetHidden();

        $what = count($ids) === 1 ? ($data['type'] === 'npc' ? 'NPC ' : 'Item ') . $ids[0] . ' is' : count($ids) . ' ' . $data['type'] . 's are';

        return back()->with('success', "$what hidden from the wiki.");
    }

    public function destroy(Request $request, string $type, int $id)
    {
        abort_unless(in_array($type, ['npc', 'item'], true), 404);
        WikiHiddenSubject::where('type', $type)->where('subject_id', $id)->delete();
        $this->data->forgetHidden();

        return back()->with('success', ($type === 'npc' ? 'NPC ' : 'Item ') . "$id is shown on the wiki again.");
    }
}
