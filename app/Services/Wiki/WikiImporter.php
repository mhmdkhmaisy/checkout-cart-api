<?php

namespace App\Services\Wiki;

use App\Models\User;
use App\Models\WikiImport;
use App\Models\WikiItem;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Stores the game's wiki data bundle as a draft import, and publishes imports.
 * Shared by POST /api/wiki/import and `php artisan wiki:import`.
 */
class WikiImporter
{
    private const CHUNK = 500;

    public function __construct(
        private WikiBundleValidator $validator,
        private WikiDiff $diff,
        private WikiUpkeep $upkeep,
    ) {
    }

    /**
     * @param string $json the decompressed body
     * @return array{status: string, import?: WikiImport, changes?: array, errors?: string[]}
     *         status is "draft" (stored), "unchanged" (same bytes as the newest import) or "invalid"
     */
    public function import(string $json, string $via): array
    {
        $sha = hash('sha256', $json);

        $newest = WikiImport::newestFirst()->first();
        if ($newest && hash_equals($newest->sha256, $sha)) {
            return ['status' => 'unchanged', 'import' => $newest];
        }

        try {
            $bundle = json_decode($json, true, 64, JSON_THROW_ON_ERROR | JSON_BIGINT_AS_STRING);
        } catch (\JsonException $e) {
            return ['status' => 'invalid', 'errors' => ['The body is not valid JSON: ' . $e->getMessage()]];
        }

        $errors = $this->validator->validate($bundle);
        if ($errors) {
            return ['status' => 'invalid', 'errors' => $errors];
        }

        $published = WikiImport::published();

        $import = DB::transaction(function () use ($bundle, $sha, $json, $via, $published) {
            $import = WikiImport::create([
                'status' => WikiImport::DRAFT,
                'schema_version' => $bundle['schemaVersion'],
                'source_branch' => $bundle['source']['branch'],
                'source_commit' => $bundle['source']['commit'],
                'generated_at' => Carbon::parse($bundle['generatedAt'])->utc(),
                'sha256' => $sha,
                'body_bytes' => strlen($json),
                'counts' => [
                    'npcs' => count($bundle['npcs']),
                    'dropTables' => count($bundle['dropTables']),
                    'items' => count($bundle['items']),
                    'lootTables' => count($bundle['lootTables'] ?? []),
                    'collectionLogs' => count($bundle['collectionLogs'] ?? []),
                ],
                'compared_to_import_id' => $published?->id,
                'uploaded_via' => $via,
            ]);

            $this->insertRows($import->id, $bundle);

            return $import;
        });

        $changes = WikiDiff::summary($this->diff->compare($published?->id, $import->id));
        $import->update(['changes' => $changes]);

        Log::info('Wiki data import stored as draft', [
            'import_id' => $import->id,
            'via' => $via,
            'branch' => $import->source_branch,
            'commit' => $import->source_commit,
            'counts' => $import->counts,
            'changes' => $changes,
        ]);

        return ['status' => 'draft', 'import' => $import, 'changes' => $changes];
    }

    /**
     * Makes $import the one the wiki shows; the previously published import becomes "superseded". Afterwards pages
     * whose title follows the game data take the new names and, when asked, NPCs and items new since the previous
     * import get draft stub pages.
     *
     * @return array{renamed: int, stubs: int}
     */
    public function publish(WikiImport $import, ?User $by, bool $stubs = false): array
    {
        $previousId = WikiImport::published()?->id;

        DB::transaction(function () use ($import, $by) {
            WikiImport::where('status', WikiImport::PUBLISHED)
                ->where('id', '!=', $import->id)
                ->update(['status' => WikiImport::SUPERSEDED]);

            $import->update([
                'status' => WikiImport::PUBLISHED,
                'published_at' => now(),
                'published_by' => $by?->id,
            ]);
        });

        $report = [
            'renamed' => $this->upkeep->followRenames($import, $by),
            'stubs' => $stubs ? $this->upkeep->createStubs($import, $previousId, $by) : 0,
        ];

        Log::info('Wiki data import published', ['import_id' => $import->id, 'by' => $by?->username] + $report);

        return $report;
    }

    private function insertRows(int $importId, array $bundle): void
    {
        $rows = [];
        foreach ($bundle['npcs'] as $n) {
            $rows[] = [
                'import_id' => $importId,
                'npc_id' => $n['id'],
                'name' => $n['name'],
                'examine' => $n['examine'] !== '' ? $n['examine'] : null,
                'combat' => $n['combat'],
                'hitpoints' => $n['hitpoints'],
                'armor' => $n['armor'],
                'max_hit' => $n['maxHit'],
                'size' => $n['size'],
                'attack_speed' => $n['attackSpeed'],
                'aggressive' => $n['aggressive'],
                'attackable' => $n['attackable'],
                'respawn_ticks' => $n['respawnTicks'],
                'slayer_level' => $n['slayerLevel'],
                'drop_table_key' => $n['dropTable'],
                'category' => $n['category'] ?? null,
                'teleports' => !empty($n['teleports']) ? json_encode($n['teleports']) : null,
                'kill_requirements' => !empty($n['killRequirements']) ? json_encode($n['killRequirements']) : null,
                'slayer_task' => $n['slayerTask'] ?? null,
            ];
        }
        $this->insert('wiki_npcs', $rows);

        $tables = [];
        $drops = [];
        foreach ($bundle['dropTables'] as $t) {
            $tables[] = [
                'import_id' => $importId,
                'key' => $t['key'],
                'drop_rate_rule' => $t['dropRateRule'],
                'npc_ids' => json_encode(array_values($t['npcIds'])),
            ];
            // Kept in the bundle's order: always, then main rarest first, then extra (the spec's order).
            foreach ($t['drops'] as $sort => $d) {
                $drops[] = [
                    'import_id' => $importId,
                    'table_key' => $t['key'],
                    'sort' => $sort,
                    'item_id' => $d['itemId'],
                    'min' => $d['min'],
                    'max' => $d['max'],
                    'chance' => $d['chance'],
                    'kind' => $d['kind'],
                    'rare' => $d['rare'],
                ];
            }
        }
        $this->insert('wiki_drop_tables', $tables);
        $this->insert('wiki_drops', $drops);

        $rows = [];
        foreach ($bundle['items'] as $i) {
            $row = [
                'import_id' => $importId,
                'item_id' => $i['id'],
                'name' => $i['name'],
                'description' => $i['description'] !== '' ? $i['description'] : null,
                'stackable' => $i['stackable'],
                'tradeable' => $i['tradeable'],
                'slot' => $i['slot'],
                'is_weapon' => $i['isWeapon'],
                'two_handed' => $i['twoHanded'],
                'attack_speed' => $i['attackSpeed'],
                'crit_chance' => $i['critChance'],
                'crit_damage' => $i['critDamage'],
                'drop_rate' => $i['dropRate'],
                'double_drop' => $i['doubleDrop'],
                'aoe' => $i['aoe'],
                'hit_count' => $i['hitCount'],
                'requirements' => $i['requirements'] ? json_encode($i['requirements']) : null,
                'is_bond' => $i['isBond'] ?? false,
                'pet_npc_id' => $i['pet']['npc'] ?? null,
                'pet_effects' => isset($i['pet']) ? json_encode(array_values($i['pet']['effects'])) : null,
            ];
            foreach (WikiItem::BONUSES as $b) {
                $row[$b] = $i['bonuses'][$b];
            }
            $rows[] = $row;
        }
        $this->insert('wiki_items', $rows);

        $rows = [];
        foreach ($bundle['lootTables'] ?? [] as $t) {
            $rows[] = [
                'import_id' => $importId,
                'kind' => $t['kind'],
                'item_id' => $t['item'],
                'name' => $t['name'],
                'rewards' => json_encode(array_map(fn ($r) => [
                    'item' => $r['item'],
                    'name' => $r['name'],
                    'amount' => $r['amount'],
                    'amount_max' => $r['amountMax'] ?? null,
                    'rarity' => $r['rarity'],
                    'group' => $r['group'],
                ], $t['rewards'])),
            ];
        }
        $this->insert('wiki_loot_tables', $rows);

        $rows = [];
        $entry = fn ($r) => ['item' => $r['item'], 'name' => $r['name'], 'amount' => $r['amount'] ?? 1];
        foreach ($bundle['collectionLogs'] ?? [] as $n => $l) {
            $rows[] = [
                'import_id' => $importId,
                'sort' => $n,
                'log_key' => $l['key'],
                'name' => $l['name'],
                'type' => $l['type'],
                'npc_ids' => json_encode(array_values($l['npcs'])),
                'item_id' => $l['item'] ?? null,
                'items' => json_encode(array_map(fn ($r) => ['item' => $r['item'], 'name' => $r['name']], $l['items'])),
                'reward' => isset($l['reward']) ? json_encode($entry($l['reward'])) : null,
                'bonus' => json_encode(array_map($entry, $l['bonus'] ?? [])),
            ];
        }
        $this->insert('wiki_collection_logs', $rows);
    }

    private function insert(string $table, array $rows): void
    {
        foreach (array_chunk($rows, self::CHUNK) as $chunk) {
            DB::table($table)->insert($chunk);
        }
    }
}
