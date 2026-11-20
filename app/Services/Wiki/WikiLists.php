<?php

namespace App\Services\Wiki;

use App\Models\WikiDrop;
use App\Models\WikiDropTable;
use App\Models\WikiItem;
use App\Models\WikiNpc;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;

/**
 * Lists built from the published import, with no author (plan section 7): /wiki/list/{name}, /wiki/list/slot/{slot}
 * and the {{list name=... | slot=...}} block. Sorting and paging are server-side, so long lists stay light.
 */
class WikiLists
{
    /** name => [title, kind (npcs, items, drops), filter, description] */
    public const LISTS = [
        'bosses' => ['Bosses', 'npcs', ['category' => 'BOSSES'], 'Bosses with their own teleport.'],
        'group-bosses' => ['Group bosses', 'npcs', ['category' => 'GROUP_BOSSES'], 'Bosses meant for a team.'],
        'global-bosses' => ['Global bosses', 'npcs', ['category' => 'GLOBAL'], 'World bosses everyone fights together.'],
        'elite' => ['Elite zones', 'npcs', ['category' => 'ELITE'], 'Monsters of the Elite zones.'],
        'zones' => ['Zones', 'npcs', ['category' => 'ZONES'], 'Monsters of the teleport zones.'],
        'monsters' => ['Monsters', 'npcs', ['category' => 'MONSTERS'], 'Monsters with a monster teleport.'],
        'shopkeepers' => ['Shopkeepers', 'npcs', ['category' => 'SHOPKEEPERS'], 'The NPCs that open a shop players can use.'],
        'slayer' => ['Slayer monsters', 'npcs', ['slayer' => true], 'Monsters Slayer masters give as tasks: normal, Boss, Blood and Galactic Slayer.'],
        'pets' => ['Pets', 'pets', ['pet' => true], 'Every pet in the game, with what it does while it follows you.'],
        'bonds' => ['Bonds', 'items', ['bond' => true], 'Bonds, and where they drop.'],
        'rare-drops' => ['Rare drops', 'drops', ['rare' => true], 'Every drop marked rare, with the monster and the odds.'],
        'elite-drops' => ['Elite zone drops', 'drops', ['category' => 'ELITE'], 'Everything the Elite zone monsters drop.'],
    ];

    /** NPC teleport category => the list that shows that group */
    public const CATEGORY_LISTS = [
        'BOSSES' => 'bosses', 'GROUP_BOSSES' => 'group-bosses', 'GLOBAL' => 'global-bosses',
        'ELITE' => 'elite', 'ZONES' => 'zones', 'MONSTERS' => 'monsters', 'SHOPKEEPERS' => 'shopkeepers',
    ];

    /** kind => [column key => [label, sortable]] */
    public const COLUMNS = [
        'npcs' => ['name' => 'Monster', 'combat' => 'Combat', 'hitpoints' => 'Hitpoints', 'max_hit' => 'Max hit', 'slayer_task' => 'Slayer task'],
        'items' => ['name' => 'Item', 'slot' => 'Slot', 'strength' => 'Str', 'ranged_strength' => 'Rng str', 'magic_damage' => 'Mag dmg', 'prayer' => 'Prayer', 'droppers' => 'Dropped by'],
        'drops' => ['item' => 'Item', 'npc' => 'Monster', 'quantity' => 'Quantity', 'odds' => 'Rarity'],
        'pets' => ['name' => 'Pet', 'effects' => 'Effects', 'droppers' => 'Dropped by'],
    ];

    private const SORTABLE = [
        'npcs' => ['name', 'combat', 'hitpoints', 'max_hit', 'slayer_task'],
        'items' => ['name', 'slot', 'strength', 'ranged_strength', 'magic_damage', 'prayer'],
        'drops' => ['item', 'npc', 'odds'],
        'pets' => ['name'],
    ];

    public const PER_PAGE = 200;

    public function __construct(private WikiData $data)
    {
    }

    /** "slot-ring" style key for a slot list, or null if the slot is unknown. "full-helmet" => FULL_HELMET */
    public static function slotFromParam(string $param): ?string
    {
        $slot = strtoupper(str_replace('-', '_', $param));

        return in_array($slot, WikiItem::SLOTS, true) ? $slot : null;
    }

    public static function slotParam(string $slot): string
    {
        return strtolower(str_replace('_', '-', $slot));
    }

    /**
     * @param string|null $name a key of LISTS, or null with $slot for a slot list
     * @return array{name: ?string, slot: ?string, title: string, kind: string, description: string,
     *               columns: array, sort: string, dir: string, rows: LengthAwarePaginator, url: string, extra: array}|null
     */
    public function get(?string $name, ?string $slot, ?string $sort = null, ?string $dir = null, int $page = 1, int $perPage = self::PER_PAGE): ?array
    {
        if ($slot !== null) {
            $def = [WikiFormat::slot($slot) . ' items', 'items', ['slot' => $slot], 'Every item worn in this slot.'];
            $url = route('wiki.list.slot', self::slotParam($slot));
        } elseif ($name !== null && isset(self::LISTS[$name])) {
            $def = self::LISTS[$name];
            $url = route('wiki.list', $name);
        } else {
            return null;
        }
        [$title, $kind, $filter, $description] = $def;

        $sort = in_array($sort, self::SORTABLE[$kind], true) ? $sort : ($kind === 'drops' ? 'odds' : 'name');
        $dir = $dir === 'desc' ? 'desc' : 'asc';
        $page = max(1, $page);

        $importId = $this->data->importId();
        $extra = [];
        if (!$importId) {
            $rows = new LengthAwarePaginator([], 0, $perPage, 1);
        } elseif ($kind === 'npcs') {
            $rows = WikiNpc::where('import_id', $importId)
                ->whereNotIn('npc_id', $this->data->hiddenIds('npc'))
                ->when(isset($filter['category']), fn ($q) => $q->where('category', $filter['category']))
                ->when(isset($filter['slayer']), fn ($q) => $q->whereNotNull('slayer_task'))
                // Slayer tiers sort in task order (Easy ... Galactic), not alphabetically.
                ->when($sort === 'slayer_task', fn ($q) => $q->orderByRaw("FIELD(slayer_task, '" . implode("', '", WikiBundleValidator::SLAYER_TASKS) . "') $dir"),
                    fn ($q) => $q->orderBy($sort, $dir))
                ->orderBy('name')->orderBy('npc_id')
                ->paginate($perPage, ['*'], 'page', $page);
        } elseif ($kind === 'items' || $kind === 'pets') {
            $rows = WikiItem::where('import_id', $importId)
                ->whereNotIn('item_id', $this->data->hiddenIds('item'))
                ->when(isset($filter['slot']), fn ($q) => $q->where('slot', $filter['slot']))
                ->when(isset($filter['pet']), fn ($q) => $q->where(fn ($w) => $w->where('slot', 'PET')->orWhereNotNull('pet_npc_id')))
                ->when(isset($filter['bond']), fn ($q) => $q->where('is_bond', true))
                ->orderBy($sort, $dir)->orderBy('name')->orderBy('item_id')
                ->paginate($perPage, ['*'], 'page', $page);
            $extra['droppers'] = $this->dropperCounts($importId, $rows->getCollection()->pluck('item_id')->all());
        } else {
            $all = $this->dropRows($importId, $filter);
            $all = $this->sortDrops($all, $sort, $dir);
            $rows = new LengthAwarePaginator($all->forPage($page, $perPage)->values(), $all->count(), $perPage, $page);
        }
        $rows->withPath($url)->appends(array_filter(['sort' => $sort === ($kind === 'drops' ? 'odds' : 'name') ? null : $sort, 'dir' => $dir === 'asc' ? null : $dir]));

        return [
            'name' => $name, 'slot' => $slot, 'title' => $title, 'kind' => $kind, 'description' => $description,
            'columns' => self::COLUMNS[$kind], 'sortable' => self::SORTABLE[$kind],
            'sort' => $sort, 'dir' => $dir, 'rows' => $rows, 'url' => $url, 'extra' => $extra,
        ];
    }

    /** Slots that have at least one item in the published import => count, in WikiFormat order. */
    public function slotCounts(): array
    {
        if (!$this->data->importId()) {
            return [];
        }
        $counts = WikiItem::where('import_id', $this->data->importId())->whereNotNull('slot')
            ->whereNotIn('item_id', $this->data->hiddenIds('item'))
            ->groupBy('slot')->selectRaw('slot, count(*) as c')->pluck('c', 'slot');
        $out = [];
        foreach (array_keys(WikiFormat::SLOTS) as $slot) {
            if (($counts[$slot] ?? 0) > 0) {
                $out[$slot] = (int) $counts[$slot];
            }
        }

        return $out;
    }

    /** item_id => number of NPCs whose table drops it */
    private function dropperCounts(int $importId, array $itemIds): array
    {
        if (!$itemIds) {
            return [];
        }
        $drops = WikiDrop::where('import_id', $importId)->whereIn('item_id', $itemIds)->get(['item_id', 'table_key']);
        $perTable = WikiNpc::where('import_id', $importId)->whereIn('drop_table_key', $drops->pluck('table_key')->unique())
            ->whereNotIn('npc_id', $this->data->hiddenIds('npc'))
            ->groupBy('drop_table_key')->selectRaw('drop_table_key, count(*) as c')->pluck('c', 'drop_table_key');
        $out = [];
        foreach ($drops->groupBy('item_id') as $itemId => $rows) {
            $out[$itemId] = $rows->pluck('table_key')->unique()->sum(fn ($key) => (int) ($perTable[$key] ?? 0));
        }

        return $out;
    }

    /** One row per NPC and drop: [npc, drop, item, rule, oneIn] */
    private function dropRows(int $importId, array $filter): Collection
    {
        $npcs = WikiNpc::where('import_id', $importId)->whereNotNull('drop_table_key')
            ->whereNotIn('npc_id', $this->data->hiddenIds('npc'))
            ->when(isset($filter['category']), fn ($q) => $q->where('category', $filter['category']))
            ->get();
        if ($npcs->isEmpty()) {
            return collect();
        }
        $keys = $npcs->pluck('drop_table_key')->unique()->values();
        $drops = WikiDrop::where('import_id', $importId)->whereIn('table_key', $keys)
            ->when(isset($filter['rare']), fn ($q) => $q->where('rare', true))
            ->whereNotIn('item_id', $this->data->hiddenIds('item'))
            ->orderBy('sort')->get()->groupBy('table_key');
        $rules = WikiDropTable::where('import_id', $importId)->whereIn('key', $keys)->pluck('drop_rate_rule', 'key');
        $items = $this->data->items($drops->flatten()->pluck('item_id')->all());

        $rows = collect();
        foreach ($npcs as $npc) {
            foreach ($drops[$npc->drop_table_key] ?? [] as $drop) {
                $item = $items[$drop->item_id] ?? null;
                $rule = $rules[$npc->drop_table_key] ?? 'normal';
                $rows->push([
                    'npc' => $npc, 'drop' => $drop, 'item' => $item, 'rule' => $rule,
                    'oneIn' => DropOdds::oneIn($rule, $drop->kind, (int) $drop->chance, (bool) $drop->rare, (bool) $item?->is_bond, 0),
                ]);
            }
        }

        return $rows;
    }

    private function sortDrops(Collection $rows, string $sort, string $dir): Collection
    {
        $name = fn ($r) => mb_strtolower($r['item']?->name ?? 'item ' . $r['drop']->item_id);
        $cmp = match ($sort) {
            'item' => fn ($a, $b) => strcmp($name($a), $name($b)) ?: strcmp(mb_strtolower($a['npc']->name), mb_strtolower($b['npc']->name)),
            'npc' => fn ($a, $b) => strcmp(mb_strtolower($a['npc']->name), mb_strtolower($b['npc']->name)) ?: strcmp($name($a), $name($b)),
            // rarest last when ascending: "every kill" (null) counts as 1
            default => fn ($a, $b) => (($a['oneIn'] ?? 1) <=> ($b['oneIn'] ?? 1)) ?: strcmp($name($a), $name($b)),
        };

        return $rows->sort(fn ($a, $b) => $dir === 'desc' ? $cmp($b, $a) : $cmp($a, $b))->values();
    }
}
