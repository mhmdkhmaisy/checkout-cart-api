<?php

namespace App\Http\Controllers;

use App\Models\WikiItem;
use App\Models\WikiNpc;
use App\Services\Wiki\WikiData;
use Illuminate\Http\Request;

/**
 * The wiki's read side (phase 2: data pages). Private until launch (wiki.access). Views exist in both designs:
 * wiki/* (current) and reforged/wiki/* (picked automatically for owners previewing Reforged); both get the same
 * variables and the same blocks (wiki/blocks/*).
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
    ];

    public function __construct(private WikiData $data)
    {
    }

    public function index()
    {
        $import = $this->data->import();
        $groups = collect();

        if ($import) {
            $npcs = WikiNpc::where('import_id', $import->id)->orderBy('name')->get(['npc_id', 'name', 'combat', 'category', 'slayer_level']);
            $groups = $npcs->groupBy(fn ($n) => $n->category ?? 'OTHER')
                ->sortBy(fn ($list, $key) => array_search($key, array_keys(self::CATEGORIES), true) === false ? 99 : array_search($key, array_keys(self::CATEGORIES), true));
        }

        return view('wiki.index', [
            'import' => $import,
            'groups' => $groups,
            'categoryLabels' => self::CATEGORIES + ['OTHER' => 'Other NPCs'],
        ]);
    }

    public function search(Request $request)
    {
        $q = trim((string) $request->query('q', ''));
        $npcs = collect();
        $items = collect();

        if ($this->data->importId() && mb_strlen($q) >= 2) {
            $like = '%' . addcslashes($q, '%_\\') . '%';
            $npcs = WikiNpc::where('import_id', $this->data->importId())
                ->where(fn ($w) => $w->where('name', 'like', $like)->orWhere('npc_id', ctype_digit($q) ? (int) $q : -1))
                ->orderByRaw('name = ? desc', [$q])->orderBy('name')->limit(50)->get();
            $items = WikiItem::where('import_id', $this->data->importId())
                ->where(fn ($w) => $w->where('name', 'like', $like)->orWhere('item_id', ctype_digit($q) ? (int) $q : -1))
                ->orderByRaw('name = ? desc', [$q])->orderBy('name')->limit(50)->get();
        }

        // One exact hit goes straight to its page.
        if ($npcs->count() + $items->count() === 1) {
            return $npcs->count()
                ? redirect()->route('wiki.npc', $npcs->first()->npc_id)
                : redirect()->route('wiki.item', $items->first()->item_id);
        }

        return view('wiki.search', [
            'import' => $this->data->import(),
            'q' => $q,
            'npcs' => $npcs,
            'items' => $items,
        ]);
    }

    public function npc(int $id)
    {
        $npc = $this->data->npc($id);
        if (!$npc) {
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
        ]);
    }

    public function item(int $id)
    {
        $item = $this->data->item($id);
        if (!$item) {
            return $this->missing('item', $id);
        }

        return view('wiki.item', [
            'import' => $this->data->import(),
            'item' => $item,
            'droppedBy' => $this->data->droppedBy($id),
        ]);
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
