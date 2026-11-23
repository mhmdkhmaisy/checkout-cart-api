<?php

namespace App\Services\Wiki;

use App\Models\WikiCollectionLog;
use App\Models\WikiDrop;
use App\Models\WikiDropTable;
use App\Models\WikiHiddenSubject;
use App\Models\WikiImport;
use App\Models\WikiItem;
use App\Models\WikiLootTable;
use App\Models\WikiNpc;
use Illuminate\Support\Collection;

/**
 * Read access to the **published** wiki import. Wiki pages and blocks go through this class only, so they
 * never pick an import themselves. Bound as a singleton (one lookup of the published import per request).
 */
class WikiData
{
    private ?WikiImport $import = null;
    private bool $loaded = false;

    public function import(): ?WikiImport
    {
        if (!$this->loaded) {
            $this->import = WikiImport::published();
            $this->loaded = true;
        }

        return $this->import;
    }

    public function importId(): ?int
    {
        return $this->import()?->id;
    }

    /** @var array<string, int[]> */
    private array $hidden = [];

    /** Game ids of the NPCs or items ($type "npc" / "item") an editor hid from the wiki. */
    public function hiddenIds(string $type): array
    {
        return $this->hidden[$type] ??= WikiHiddenSubject::where('type', $type)->pluck('subject_id')->map(fn ($id) => (int) $id)->all();
    }

    public function isHidden(string $type, int $id): bool
    {
        return in_array($id, $this->hiddenIds($type), true);
    }

    /** Call after hiding or showing something, so the same request sees the change. */
    public function forgetHidden(): void
    {
        $this->hidden = [];
    }

    public function npc(int $npcId): ?WikiNpc
    {
        return $this->importId() ? WikiNpc::where('import_id', $this->importId())->where('npc_id', $npcId)->first() : null;
    }

    public function item(int $itemId): ?WikiItem
    {
        return $this->importId() ? WikiItem::where('import_id', $this->importId())->where('item_id', $itemId)->first() : null;
    }

    /** @return Collection<int, WikiItem> keyed by item_id */
    public function items(array $itemIds): Collection
    {
        if (!$this->importId() || !$itemIds) {
            return collect();
        }

        return WikiItem::where('import_id', $this->importId())->whereIn('item_id', array_unique($itemIds))->get()->keyBy('item_id');
    }

    /** The loot tables of an item: the box it opens ("box") and/or the chest its key opens ("chest"). */
    public function lootTables(int $itemId): Collection
    {
        return $this->importId()
            ? WikiLootTable::where('import_id', $this->importId())->where('item_id', $itemId)->orderBy('kind')->get()
            : collect();
    }

    /**
     * The collection logs about an NPC (its kills fill them), a box or key item, or with a log key: one log. In the
     * game's order.
     *
     * @return Collection<int, WikiCollectionLog>
     */
    public function collectionLogs(?int $npcId = null, ?int $itemId = null, ?string $key = null): Collection
    {
        if (!$this->importId()) {
            return collect();
        }
        $logs = $this->allCollectionLogs();
        if ($key !== null) {
            return $logs->filter(fn ($l) => strcasecmp($l->log_key, $key) === 0)->values();
        }
        if ($npcId !== null) {
            return $logs->filter(fn ($l) => in_array($npcId, $l->npc_ids, true))->values();
        }

        return $itemId !== null ? $logs->where('item_id', $itemId)->values() : collect();
    }

    private ?Collection $logs = null;

    private function allCollectionLogs(): Collection
    {
        return $this->logs ??= WikiCollectionLog::where('import_id', $this->importId())->orderBy('sort')->get();
    }

    /** Every box and key item id with a loot table, keyed by item id => kind. */
    public function lootItemIds(): array
    {
        return $this->importId() ? WikiLootTable::where('import_id', $this->importId())->pluck('kind', 'item_id')->all() : [];
    }

    public function dropTable(string $key): ?WikiDropTable
    {
        return $this->importId() ? WikiDropTable::where('import_id', $this->importId())->where('key', $key)->first() : null;
    }

    /** The NPC's drops in the server's order (always, main rarest first, extra), or an empty collection. */
    public function dropsFor(WikiNpc $npc): Collection
    {
        if (!$npc->drop_table_key) {
            return collect();
        }

        return WikiDrop::where('import_id', $npc->import_id)
            ->where('table_key', $npc->drop_table_key)
            ->orderBy('sort')
            ->get();
    }

    /**
     * Every NPC that drops the item: [['npc' => WikiNpc, 'drop' => WikiDrop, 'rule' => string], ...].
     */
    public function droppedBy(int $itemId): Collection
    {
        if (!$this->importId()) {
            return collect();
        }

        $drops = WikiDrop::where('import_id', $this->importId())->where('item_id', $itemId)->get();
        if ($drops->isEmpty()) {
            return collect();
        }

        $tables = WikiDropTable::where('import_id', $this->importId())
            ->whereIn('key', $drops->pluck('table_key')->unique())
            ->get()
            ->keyBy('key');
        $npcs = WikiNpc::where('import_id', $this->importId())
            ->whereIn('drop_table_key', $tables->keys())
            ->whereNotIn('npc_id', $this->hiddenIds('npc'))
            ->orderBy('name')
            ->get();

        $rows = collect();
        foreach ($npcs as $npc) {
            foreach ($drops->where('table_key', $npc->drop_table_key) as $drop) {
                $rows->push(['npc' => $npc, 'drop' => $drop, 'rule' => $tables[$npc->drop_table_key]->drop_rate_rule]);
            }
        }

        return $rows;
    }
}
