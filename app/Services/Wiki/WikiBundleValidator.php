<?php

namespace App\Services\Wiki;

use App\Models\WikiDrop;
use App\Models\WikiDropTable;
use App\Models\WikiItem;

/**
 * Checks a decoded wiki data bundle against the export spec (schema version 1, in the remaster repo at
 * docs/wiki/api/wiki-data-export.md). Unknown extra fields are ignored so the exporter can add fields first.
 *
 * Optional fields this site already reads: npcs[].category, npcs[].teleports, npcs[].killRequirements, npcs[].slayerTask, items[].isBond, items[].pet,
 * lootTables (loot box and key chest rewards, no weights) (docs/wiki-plan.md, section 3a).
 */
class WikiBundleValidator
{
    public const MAX_ERRORS = 100;

    public const NPC_CATEGORIES = ['MONSTERS', 'ZONES', 'BOSSES', 'GROUP_BOSSES', 'ELITE', 'GLOBAL', 'SHOPKEEPERS'];

    /** npcs[].slayerTask values, in task order. */
    public const SLAYER_TASKS = ['Easy', 'Medium', 'Hard', 'Boss', 'Blood', 'Galactic'];

    private array $errors = [];

    /** @return string[] empty when the bundle is valid */
    public function validate(mixed $bundle): array
    {
        $this->errors = [];

        if (!is_array($bundle) || array_is_list($bundle)) {
            return ['The body must be a JSON object.'];
        }

        $versions = config('wiki.schema_versions', [1]);
        if (!isset($bundle['schemaVersion']) || !is_int($bundle['schemaVersion'])) {
            return ['schemaVersion is missing or not an integer.'];
        }
        if (!in_array($bundle['schemaVersion'], $versions, true)) {
            return ["schemaVersion {$bundle['schemaVersion']} is not supported (supported: " . implode(', ', $versions) . ').'];
        }

        $this->string($bundle['source']['branch'] ?? null, 'source.branch', 100);
        $this->string($bundle['source']['commit'] ?? null, 'source.commit', 64);
        $generatedAt = $bundle['generatedAt'] ?? null;
        if (!is_string($generatedAt) || strtotime($generatedAt) === false) {
            $this->error('generatedAt must be an ISO 8601 date.');
        }

        foreach (['npcs', 'dropTables', 'items'] as $list) {
            if (!isset($bundle[$list]) || !is_array($bundle[$list]) || !array_is_list($bundle[$list])) {
                $this->error("$list must be an array.");
            }
        }
        if ($this->errors) {
            return $this->errors;
        }

        foreach (['npcs', 'dropTables', 'items'] as $list) {
            $count = $bundle['counts'][$list] ?? null;
            if (!is_int($count)) {
                $this->error("counts.$list is missing or not an integer.");
            } elseif ($count !== count($bundle[$list])) {
                $this->error("counts.$list is $count but $list has " . count($bundle[$list]) . ' entries (bundle cut off?).');
            }
        }

        $itemIds = $this->checkItems($bundle['items']);
        $npcIds = $this->checkNpcs($bundle['npcs']);
        $tableKeys = $this->checkDropTables($bundle['dropTables'], $npcIds, $itemIds);

        foreach ($bundle['npcs'] as $i => $npc) {
            $key = $npc['dropTable'] ?? null;
            if (is_string($key) && !isset($tableKeys[$key])) {
                $this->error("npcs[$i].dropTable \"$key\" is not in dropTables.");
            }
        }

        if (array_key_exists('lootTables', $bundle)) {
            $this->checkLootTables($bundle['lootTables']);
        }

        if (array_key_exists('collectionLogs', $bundle)) {
            $this->checkCollectionLogs($bundle['collectionLogs']);
        }

        return array_slice($this->errors, 0, self::MAX_ERRORS);
    }

    /**
     * Optional collectionLogs (added 2026-11-23): [{key, name, type, npcs: [id], item: id|null, items: [{item, name}],
     * reward: {item, name, amount}|null, bonus: [{item, name, amount}]}], in the game's order. Item ids need not be
     * exported items (the page shows them unlinked).
     */
    private function checkCollectionLogs(mixed $logs): void
    {
        if (!is_array($logs) || !array_is_list($logs)) {
            $this->error('collectionLogs must be an array.');

            return;
        }
        $seen = [];
        $item = function (mixed $r, string $q, bool $amount) {
            if (!is_array($r)) {
                $this->error("$q must be an object.");

                return;
            }
            $this->int($r['item'] ?? null, "$q.item");
            $this->string($r['name'] ?? null, "$q.name", 255, true);
            if ($amount) {
                $this->int($r['amount'] ?? null, "$q.amount");
            }
        };
        foreach ($logs as $i => $l) {
            $p = "collectionLogs[$i]";
            if (!is_array($l)) {
                $this->error("$p must be an object.");
                continue;
            }
            if ($this->string($l['key'] ?? null, "$p.key", 80)) {
                if (isset($seen[$l['key']])) {
                    $this->error("$p: key {$l['key']} is used twice.");
                }
                $seen[$l['key']] = true;
            }
            $this->string($l['name'] ?? null, "$p.name", 120);
            $this->string($l['type'] ?? null, "$p.type", 20);
            if (!is_array($l['npcs'] ?? null) || !array_is_list($l['npcs'])) {
                $this->error("$p.npcs must be an array.");
            } else {
                foreach ($l['npcs'] as $j => $n) {
                    $this->int($n, "$p.npcs[$j]");
                }
            }
            if (($l['item'] ?? null) !== null) {
                $this->int($l['item'], "$p.item");
            }
            if (!is_array($l['items'] ?? null) || !array_is_list($l['items']) || !$l['items']) {
                $this->error("$p.items must be a non-empty array.");
            } else {
                foreach ($l['items'] as $j => $r) {
                    $item($r, "$p.items[$j]", false);
                }
            }
            if (($l['reward'] ?? null) !== null) {
                $item($l['reward'], "$p.reward", true);
            }
            foreach (is_array($l['bonus'] ?? null) ? $l['bonus'] : [] as $j => $r) {
                $item($r, "$p.bonus[$j]", true);
            }
        }
    }

    /**
     * Optional lootTables: [{kind: box|chest|goodiebag, item, name, rewards: [{item, name, amount, [amountMax,] rarity, group: common|rare}]}].
     * item is the box, or the chest's key. Reward items need not be exported items (the page falls back to the name).
     */
    private function checkLootTables(mixed $tables): void
    {
        if (!is_array($tables) || !array_is_list($tables)) {
            $this->error('lootTables must be an array.');

            return;
        }
        $seen = [];
        foreach ($tables as $i => $t) {
            $p = "lootTables[$i]";
            if (!is_array($t)) {
                $this->error("$p must be an object.");
                continue;
            }
            if (!in_array($t['kind'] ?? null, ['box', 'chest', 'goodiebag'], true)) {
                $this->error("$p.kind must be \"box\", \"chest\" or \"goodiebag\".");
            }
            if ($this->int($t['item'] ?? null, "$p.item")) {
                $key = ($t['kind'] ?? '') . ':' . $t['item'];
                if (isset($seen[$key])) {
                    $this->error("$p: item {$t['item']} has more than one {$t['kind']} table.");
                }
                $seen[$key] = true;
            }
            $this->string($t['name'] ?? null, "$p.name", 120);
            $rewards = $t['rewards'] ?? null;
            if (!is_array($rewards) || !array_is_list($rewards)) {
                $this->error("$p.rewards must be an array.");
                continue;
            }
            foreach ($rewards as $j => $r) {
                $q = "$p.rewards[$j]";
                if (!is_array($r)) {
                    $this->error("$q must be an object.");
                    continue;
                }
                $this->int($r['item'] ?? null, "$q.item");
                $this->string($r['name'] ?? null, "$q.name", 255, true);
                $this->int($r['amount'] ?? null, "$q.amount");
                if (array_key_exists('amountMax', $r)) {
                    $this->int($r['amountMax'], "$q.amountMax");
                }
                $this->string($r['rarity'] ?? null, "$q.rarity", 30);
                if (!in_array($r['group'] ?? null, ['common', 'rare'], true)) {
                    $this->error("$q.group must be \"common\" or \"rare\".");
                }
            }
        }
    }

    /** @return array<int,true> item ids */
    private function checkItems(array $items): array
    {
        $ids = [];
        foreach ($items as $i => $item) {
            $p = "items[$i]";
            if (!is_array($item)) {
                $this->error("$p must be an object.");
                continue;
            }
            if ($this->int($item['id'] ?? null, "$p.id")) {
                if (isset($ids[$item['id']])) {
                    $this->error("$p.id {$item['id']} appears more than once.");
                }
                $ids[$item['id']] = true;
            }
            $this->string($item['name'] ?? null, "$p.name", 255);
            $this->string($item['description'] ?? null, "$p.description", 65535, true);
            foreach (['stackable', 'tradeable', 'isWeapon', 'twoHanded'] as $f) {
                $this->bool($item[$f] ?? null, "$p.$f");
            }
            $slot = $item['slot'] ?? null;
            if ($slot !== null && !in_array($slot, WikiItem::SLOTS, true)) {
                $this->error("$p.slot " . json_encode($slot) . ' is not a known slot.');
            }
            foreach (['attackSpeed', 'aoe', 'hitCount'] as $f) {
                $this->int($item[$f] ?? null, "$p.$f");
            }
            foreach (['critChance', 'critDamage', 'dropRate', 'doubleDrop'] as $f) {
                $this->int($item[$f] ?? null, "$p.$f", true);
            }
            $bonuses = $item['bonuses'] ?? null;
            if (!is_array($bonuses)) {
                $this->error("$p.bonuses must be an object.");
            } else {
                foreach (WikiItem::BONUSES as $b) {
                    $this->int($bonuses[$b] ?? null, "$p.bonuses.$b", true);
                }
            }
            $req = $item['requirements'] ?? null;
            if (!is_array($req) || ($req !== [] && array_is_list($req))) {
                $this->error("$p.requirements must be an object.");
            } else {
                foreach ($req as $skill => $level) {
                    $this->int($level, "$p.requirements.$skill");
                }
            }
            if (array_key_exists('pet', $item) && $item['pet'] !== null) {
                // {npc: the NPC that follows the player, effects: [player-facing lines]}
                $pet = $item['pet'];
                if (!is_array($pet) || array_is_list($pet)) {
                    $this->error("$p.pet must be an object.");
                } else {
                    $this->int($pet['npc'] ?? null, "$p.pet.npc");
                    $effects = $pet['effects'] ?? null;
                    if (!is_array($effects) || !array_is_list($effects)) {
                        $this->error("$p.pet.effects must be an array.");
                    } else {
                        foreach ($effects as $j => $e) {
                            $this->string($e, "$p.pet.effects[$j]", 300);
                        }
                    }
                }
            }
            if (array_key_exists('isBond', $item)) {
                $this->bool($item['isBond'], "$p.isBond");
            }
        }

        return $ids;
    }

    /** @return array<int,true> npc ids */
    private function checkNpcs(array $npcs): array
    {
        $ids = [];
        foreach ($npcs as $i => $npc) {
            $p = "npcs[$i]";
            if (!is_array($npc)) {
                $this->error("$p must be an object.");
                continue;
            }
            if ($this->int($npc['id'] ?? null, "$p.id")) {
                if (isset($ids[$npc['id']])) {
                    $this->error("$p.id {$npc['id']} appears more than once.");
                }
                $ids[$npc['id']] = true;
            }
            $this->string($npc['name'] ?? null, "$p.name", 255);
            $this->string($npc['examine'] ?? null, "$p.examine", 65535, true);
            foreach (['combat', 'hitpoints', 'armor', 'maxHit', 'attackSpeed', 'respawnTicks', 'slayerLevel'] as $f) {
                $this->int($npc[$f] ?? null, "$p.$f");
            }
            if ($this->int($npc['size'] ?? null, "$p.size") && ($npc['size'] < 1 || $npc['size'] > 255)) {
                $this->error("$p.size {$npc['size']} is out of range.");
            }
            $this->bool($npc['aggressive'] ?? null, "$p.aggressive");
            $this->bool($npc['attackable'] ?? null, "$p.attackable");
            if (!array_key_exists('dropTable', $npc)) {
                $this->error("$p.dropTable is missing (use null for none).");
            } elseif ($npc['dropTable'] !== null) {
                $this->string($npc['dropTable'], "$p.dropTable", 100);
            }
            $category = $npc['category'] ?? null;
            if ($category !== null && !in_array($category, self::NPC_CATEGORIES, true)) {
                $this->error("$p.category " . json_encode($category) . ' is not a known category.');
            }
            $this->checkTeleports($npc['teleports'] ?? null, "$p.teleports");
            if (isset($npc['killRequirements'])) {
                if (!is_array($npc['killRequirements']) || !array_is_list($npc['killRequirements'])) {
                    $this->error("$p.killRequirements must be a list.");
                } else {
                    foreach ($npc['killRequirements'] as $j => $k) {
                        $this->int($k['npc'] ?? null, "$p.killRequirements[$j].npc");
                        $this->int($k['amount'] ?? null, "$p.killRequirements[$j].amount");
                    }
                }
            }
            if (isset($npc['slayerTask']) && !in_array($npc['slayerTask'], self::SLAYER_TASKS, true)) {
                $this->error("$p.slayerTask " . json_encode($npc['slayerTask']) . ' must be one of ' . implode(', ', self::SLAYER_TASKS) . '.');
            }
        }

        return $ids;
    }

    /** Optional npcs[].teleports: [{name, tab, group, requirements: [{type, text, npc?, amount?}]}]. */
    private function checkTeleports(mixed $teleports, string $p): void
    {
        if ($teleports === null) {
            return;
        }
        if (!is_array($teleports) || !array_is_list($teleports)) {
            $this->error("$p must be a list.");
            return;
        }
        foreach ($teleports as $j => $t) {
            foreach (['name', 'tab', 'group'] as $f) {
                $this->string($t[$f] ?? null, "{$p}[$j].$f", 100);
            }
            $reqs = $t['requirements'] ?? [];
            if (!is_array($reqs) || !array_is_list($reqs)) {
                $this->error("{$p}[$j].requirements must be a list.");
                continue;
            }
            foreach ($reqs as $k => $r) {
                $this->string($r['text'] ?? null, "{$p}[$j].requirements[$k].text", 255);
            }
        }
    }

    /** @return array<string,true> table keys */
    private function checkDropTables(array $tables, array $npcIds, array $itemIds): array
    {
        $keys = [];
        foreach ($tables as $i => $table) {
            $p = "dropTables[$i]";
            if (!is_array($table)) {
                $this->error("$p must be an object.");
                continue;
            }
            if ($this->string($table['key'] ?? null, "$p.key", 100)) {
                if (isset($keys[$table['key']])) {
                    $this->error("$p.key \"{$table['key']}\" appears more than once.");
                }
                $keys[$table['key']] = true;
            }
            if (!in_array($table['dropRateRule'] ?? null, WikiDropTable::RULES, true)) {
                $this->error("$p.dropRateRule must be one of " . implode(', ', WikiDropTable::RULES) . '.');
            }
            $npcList = $table['npcIds'] ?? null;
            if (!is_array($npcList) || !array_is_list($npcList)) {
                $this->error("$p.npcIds must be an array.");
            } else {
                foreach ($npcList as $j => $npcId) {
                    if ($this->int($npcId, "$p.npcIds[$j]") && !isset($npcIds[$npcId])) {
                        $this->error("$p.npcIds[$j] $npcId is not in npcs.");
                    }
                }
            }
            $drops = $table['drops'] ?? null;
            if (!is_array($drops) || !array_is_list($drops)) {
                $this->error("$p.drops must be an array.");
                continue;
            }
            if (count($drops) > 65535) {
                $this->error("$p.drops has too many entries.");
                continue;
            }
            foreach ($drops as $j => $drop) {
                $d = "$p.drops[$j]";
                if (!is_array($drop)) {
                    $this->error("$d must be an object.");
                    continue;
                }
                if ($this->int($drop['itemId'] ?? null, "$d.itemId") && !isset($itemIds[$drop['itemId']])) {
                    $this->error("$d.itemId {$drop['itemId']} is not in items.");
                }
                $minOk = $this->int($drop['min'] ?? null, "$d.min");
                $maxOk = $this->int($drop['max'] ?? null, "$d.max");
                if ($minOk && $maxOk && $drop['max'] < $drop['min']) {
                    $this->error("$d.max is below min.");
                }
                $this->int($drop['chance'] ?? null, "$d.chance");
                if (!in_array($drop['kind'] ?? null, WikiDrop::KINDS, true)) {
                    $this->error("$d.kind must be one of " . implode(', ', WikiDrop::KINDS) . '.');
                }
                $this->bool($drop['rare'] ?? null, "$d.rare");
            }
        }

        return $keys;
    }

    private function int(mixed $value, string $path, bool $signed = false): bool
    {
        if (!is_int($value) || (!$signed && $value < 0)) {
            $this->error("$path must be " . ($signed ? 'an integer' : 'a whole number of 0 or more') . '.');

            return false;
        }

        return true;
    }

    private function bool(mixed $value, string $path): bool
    {
        if (!is_bool($value)) {
            $this->error("$path must be true or false.");

            return false;
        }

        return true;
    }

    private function string(mixed $value, string $path, int $max, bool $allowEmpty = false): bool
    {
        if (!is_string($value) || (!$allowEmpty && trim($value) === '')) {
            $this->error("$path must be " . ($allowEmpty ? 'a string' : 'a non-empty string') . '.');

            return false;
        }
        if (mb_strlen($value) > $max) {
            $this->error("$path is longer than $max characters.");

            return false;
        }

        return true;
    }

    private function error(string $message): void
    {
        $this->errors[] = $message;
    }
}
