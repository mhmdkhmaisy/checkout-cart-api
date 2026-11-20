<?php

namespace App\Services\Wiki;

use App\Models\WikiDrop;
use App\Models\WikiItem;
use Illuminate\Support\Facades\DB;

/**
 * What changes between two wiki imports: NPCs, items and drop tables added, removed or changed, field by field.
 * `compare(null, $id)` treats everything as added (first import).
 */
class WikiDiff
{
    private const NPC_FIELDS = [
        'name', 'examine', 'combat', 'hitpoints', 'armor', 'max_hit', 'size', 'attack_speed', 'aggressive',
        'attackable', 'respawn_ticks', 'slayer_level', 'slayer_task', 'drop_table_key', 'category',
    ];

    private const ITEM_FIELDS = [
        'name', 'description', 'stackable', 'tradeable', 'slot', 'is_weapon', 'two_handed', 'attack_speed',
        'crit_chance', 'crit_damage', 'drop_rate', 'double_drop', 'aoe', 'hit_count', 'requirements', 'is_bond', 'pet_npc_id', 'pet_effects',
    ];

    /**
     * @return array{npcs: array, items: array, dropTables: array} each with added [id => name],
     *         removed [id => name] and changed [id => ['name' => ..., 'fields' => [[field, before, after], ...]]]
     */
    public function compare(?int $fromImportId, int $toImportId): array
    {
        $itemNames = $this->itemNames($toImportId) + ($fromImportId ? $this->itemNames($fromImportId) : []);

        return [
            'npcs' => $this->diffRows(
                $fromImportId ? $this->npcs($fromImportId) : [],
                $this->npcs($toImportId),
            ),
            'items' => $this->diffRows(
                $fromImportId ? $this->items($fromImportId) : [],
                $this->items($toImportId),
            ),
            'dropTables' => $this->diffTables(
                $fromImportId ? $this->tables($fromImportId) : [],
                $this->tables($toImportId),
                $itemNames,
            ),
            'lootTables' => $this->diffRows(
                $fromImportId ? $this->lootTables($fromImportId, $itemNames) : [],
                $this->lootTables($toImportId, $itemNames),
            ),
        ];
    }

    /** The `changes` summary stored on an import and returned by the API: counts only. */
    public static function summary(array $diff): array
    {
        $out = [];
        foreach ($diff as $kind => $parts) {
            $out[$kind] = [
                'added' => count($parts['added']),
                'changed' => count($parts['changed']),
                'removed' => count($parts['removed']),
            ];
        }

        return $out;
    }

    private function diffRows(array $before, array $after): array
    {
        $result = ['added' => [], 'removed' => [], 'changed' => []];
        foreach ($after as $id => $row) {
            if (!isset($before[$id])) {
                $result['added'][$id] = $row['name'];
                continue;
            }
            $fields = [];
            foreach ($row as $field => $value) {
                $old = $before[$id][$field] ?? null;
                if ($old !== $value) {
                    $fields[] = [$field, $old, $value];
                }
            }
            if ($fields) {
                $result['changed'][$id] = ['name' => $row['name'], 'fields' => $fields];
            }
        }
        foreach ($before as $id => $row) {
            if (!isset($after[$id])) {
                $result['removed'][$id] = $row['name'];
            }
        }
        ksort($result['added']);
        ksort($result['removed']);
        ksort($result['changed']);

        return $result;
    }

    private function diffTables(array $before, array $after, array $itemNames): array
    {
        $result = ['added' => [], 'removed' => [], 'changed' => []];
        foreach ($after as $key => $table) {
            $label = $key . ' (NPC ' . implode(', ', $table['npc_ids']) . ')';
            if (!isset($before[$key])) {
                $result['added'][$key] = $label;
                continue;
            }
            $old = $before[$key];
            $fields = [];
            if ($old['rule'] !== $table['rule']) {
                $fields[] = ['drop rate rule', $old['rule'], $table['rule']];
            }
            if ($old['npc_ids'] !== $table['npc_ids']) {
                $fields[] = ['NPCs', implode(', ', $old['npc_ids']), implode(', ', $table['npc_ids'])];
            }
            foreach ($table['drops'] as $dk => $drop) {
                $name = $this->dropLabel($dk, $itemNames);
                if (!isset($old['drops'][$dk])) {
                    $fields[] = [$name, null, $this->dropText($drop)];
                } elseif ($old['drops'][$dk] !== $drop) {
                    $fields[] = [$name, $this->dropText($old['drops'][$dk]), $this->dropText($drop)];
                }
            }
            foreach ($old['drops'] as $dk => $drop) {
                if (!isset($table['drops'][$dk])) {
                    $fields[] = [$this->dropLabel($dk, $itemNames), $this->dropText($drop), null];
                }
            }
            if ($fields) {
                $result['changed'][$key] = ['name' => $label, 'fields' => $fields];
            }
        }
        foreach ($before as $key => $table) {
            if (!isset($after[$key])) {
                $result['removed'][$key] = $key . ' (NPC ' . implode(', ', $table['npc_ids']) . ')';
            }
        }
        ksort($result['added']);
        ksort($result['removed']);
        ksort($result['changed']);

        return $result;
    }

    private function dropLabel(string $dropKey, array $itemNames): string
    {
        [$itemId, $kind] = explode(':', $dropKey);

        return ($itemNames[(int) $itemId] ?? 'Item') . " ($itemId, $kind)";
    }

    private function dropText(array $drop): string
    {
        $qty = $drop['min'] === $drop['max'] ? number_format($drop['min']) : number_format($drop['min']) . '-' . number_format($drop['max']);

        return $qty . ' x ' . WikiDrop::formatOdds($drop['kind'], $drop['chance']) . ($drop['rare'] ? ', rare' : '');
    }

    private function npcs(int $importId): array
    {
        $out = [];
        foreach (DB::table('wiki_npcs')->where('import_id', $importId)->orderBy('npc_id')->get() as $row) {
            $out[$row->npc_id] = $this->pick($row, self::NPC_FIELDS);
        }

        return $out;
    }

    private function items(int $importId): array
    {
        $out = [];
        $fields = array_merge(self::ITEM_FIELDS, WikiItem::BONUSES);
        foreach (DB::table('wiki_items')->where('import_id', $importId)->orderBy('item_id')->get() as $row) {
            $out[$row->item_id] = $this->pick($row, $fields);
        }

        return $out;
    }

    /** Loot tables keyed "box:<item>" / "chest:<key>", rewards as one readable line (no weights are exported). */
    private function lootTables(int $importId, array $itemNames): array
    {
        $out = [];
        foreach (DB::table('wiki_loot_tables')->where('import_id', $importId)->get() as $row) {
            $rewards = array_map(
                fn ($r) => ($itemNames[$r['item']] ?? ($r['name'] ?: 'Item ' . $r['item'])) . ($r['amount'] > 1 ? ' x' . $r['amount'] : '') . " ({$r['rarity']}, {$r['group']})",
                json_decode($row->rewards, true) ?: [],
            );
            sort($rewards);
            $out["{$row->kind}:{$row->item_id}"] = ['name' => $row->name, 'rewards' => implode('; ', $rewards)];
        }
        ksort($out);

        return $out;
    }

    private function itemNames(int $importId): array
    {
        return DB::table('wiki_items')->where('import_id', $importId)->pluck('name', 'item_id')->all();
    }

    /**
     * Drop tables keyed by `key`, each drop keyed "itemId:kind:n" (n counts repeats of the same item and kind,
     * so a table that lists one item twice still compares entry by entry).
     */
    private function tables(int $importId): array
    {
        $out = [];
        foreach (DB::table('wiki_drop_tables')->where('import_id', $importId)->get() as $row) {
            $npcIds = json_decode($row->npc_ids, true) ?: [];
            sort($npcIds);
            $out[$row->key] = ['rule' => $row->drop_rate_rule, 'npc_ids' => $npcIds, 'drops' => []];
        }
        $seen = [];
        $drops = DB::table('wiki_drops')->where('import_id', $importId)->orderBy('table_key')->orderBy('sort')->get();
        foreach ($drops as $row) {
            $base = $row->item_id . ':' . $row->kind;
            $n = $seen[$row->table_key][$base] = ($seen[$row->table_key][$base] ?? -1) + 1;
            $out[$row->table_key]['drops']["$base:$n"] = [
                'min' => (int) $row->min,
                'max' => (int) $row->max,
                'chance' => (int) $row->chance,
                'kind' => $row->kind,
                'rare' => (bool) $row->rare,
            ];
        }

        return $out;
    }

    /** Normalised values, so ints, bools and json compare the same from either import. */
    private function pick(object $row, array $fields): array
    {
        $out = [];
        foreach ($fields as $field) {
            $value = $row->$field ?? null;
            if (in_array($field, ['stackable', 'tradeable', 'is_weapon', 'two_handed', 'is_bond', 'aggressive', 'attackable'], true)) {
                $value = (bool) $value;
            } elseif ($field === 'requirements') {
                $decoded = $value === null ? [] : (json_decode($value, true) ?: []);
                ksort($decoded);
                $value = $decoded ? json_encode($decoded) : null;
            } elseif (is_numeric($value) && !in_array($field, ['name', 'examine', 'description'], true)) {
                $value = (int) $value;
            } elseif ($value === '') {
                $value = null;
            }
            $out[$field] = $value;
        }

        return $out;
    }
}
