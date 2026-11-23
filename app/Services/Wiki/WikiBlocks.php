<?php

namespace App\Services\Wiki;

use App\Http\Controllers\WikiController;
use App\Models\WikiItem;

/**
 * Draws the data blocks a page places with {{name key=value}} (spec: "Blocks in the page text"), from the
 * published import, using the same partials as the data pages (wiki/blocks/*), so both look the same.
 */
class WikiBlocks
{
    /** block name => [argument it needs, what it shows] */
    public const BLOCKS = [
        'infobox' => ['npc|item', 'Infobox of an NPC or item'],
        'drops' => ['npc', 'Drop table of an NPC'],
        'stats' => ['item', 'Equipment stats of an item'],
        'droppedby' => ['item', 'Every NPC that drops an item'],
        'list' => ['name|slot', 'A list from the game data: name=pets, bonds, bosses, slayer, rare-drops... or slot=RING'],
        'loot' => ['item', 'Rewards of a loot box (item=<box>) or a key chest (item=<key>), by rarity, never with chances'],
        'log' => ['npc|item|key', 'Collection log: its items as slots and what completing it pays (npc=<id>, item=<box or key> or key=<log key>)'],
        'recipe' => ['make', 'An item upgrade: make=<result> needs=<id>x<amount>,... [lost=<ids>|all] [rate=<%>] [mark=<id>]'],
    ];

    // Rows an embedded list shows before its "All N" link.
    private const LIST_ROWS = 50;

    public function __construct(private WikiData $data, private WikiLists $lists)
    {
    }

    /**
     * @param array<string,string> $args
     * @return array{html: string, key: ?string} key is "drops:npc:3224" etc. for the default-layout check
     */
    public function render(string $name, array $args): array
    {
        $name = strtolower($name);
        if (!isset(self::BLOCKS[$name])) {
            return ['html' => $this->problem('Unknown block {{' . $name . '}}. Blocks: ' . implode(', ', array_keys(self::BLOCKS)) . '.'), 'key' => null];
        }

        $npcId = isset($args['npc']) && ctype_digit($args['npc']) ? (int) $args['npc'] : null;
        $itemId = isset($args['item']) && ctype_digit($args['item']) ? (int) $args['item'] : null;

        if (!$this->data->importId()) {
            return ['html' => $this->problem('No game data is published yet.'), 'key' => null];
        }

        if ($name === 'list') {
            return ['html' => $this->listBlock($args), 'key' => null];
        }

        if ($name === 'recipe') {
            return ['html' => $this->recipeBlock($args), 'key' => null];
        }

        if ($name === 'log') {
            return ['html' => $this->logBlock($npcId, $itemId, isset($args['key']) ? trim($args['key']) : null), 'key' => null];
        }

        if (in_array($name, ['infobox', 'drops'], true) && $npcId !== null) {
            $npc = $this->data->npc($npcId);
            if (!$npc) {
                return ['html' => $this->gone("NPC {$npcId}"), 'key' => "$name:npc:$npcId"];
            }
            if ($name === 'infobox') {
                $html = view('wiki.blocks.npc-infobox', [
                    'npc' => $npc,
                    'categoryLabel' => WikiController::CATEGORIES[$npc->category] ?? null,
                ])->render();
            } else {
                $drops = $this->data->dropsFor($npc);
                $html = view('wiki.blocks.drops', [
                    'npc' => $npc,
                    'table' => $npc->drop_table_key ? $this->data->dropTable($npc->drop_table_key) : null,
                    'drops' => $drops,
                    'items' => $this->data->items($drops->pluck('item_id')->all()),
                ])->render();
            }

            return ['html' => $html, 'key' => "$name:npc:$npcId"];
        }

        if ($name === 'loot' && $itemId !== null) {
            return ['html' => $this->lootBlock($itemId), 'key' => "loot:item:$itemId"];
        }

        if (in_array($name, ['infobox', 'stats', 'droppedby'], true) && $itemId !== null) {
            $item = $this->data->item($itemId);
            if (!$item) {
                return ['html' => $this->gone("Item {$itemId}"), 'key' => "$name:item:$itemId"];
            }
            $html = match ($name) {
                'infobox' => view('wiki.blocks.item-infobox', ['item' => $item])->render(),
                'stats' => view('wiki.blocks.stats', ['item' => $item])->render(),
                'droppedby' => view('wiki.blocks.dropped-by', ['item' => $item, 'droppedBy' => $this->data->droppedBy($itemId)])->render(),
            };

            return ['html' => $html, 'key' => "$name:item:$itemId"];
        }

        $needs = self::BLOCKS[$name][0];

        $example = '{{' . $name . ' ' . explode('|', $needs)[0] . '=3224}}';

        return ['html' => $this->problem('{{' . $name . '}} needs ' . str_replace('|', ' or ', $needs) . "=<id>, e.g. {$example}."), 'key' => null];
    }

    private function listBlock(array $args): string
    {
        $slot = isset($args['slot']) ? WikiLists::slotFromParam($args['slot']) : null;
        $name = isset($args['name']) ? strtolower($args['name']) : null;
        if (isset($args['slot']) && !$slot) {
            return $this->problem('Unknown slot "' . $args['slot'] . '". Slots: ' . implode(', ', array_map([WikiLists::class, 'slotParam'], WikiItem::SLOTS)) . '.');
        }
        $list = $this->lists->get($slot ? null : $name, $slot, $args['sort'] ?? null, $args['dir'] ?? null, 1, self::LIST_ROWS);
        if (!$list) {
            return $this->problem('{{list}} needs name=' . implode('|', array_keys(WikiLists::LISTS)) . ' or slot=<slot>, e.g. {{list name=pets}}.');
        }

        return view('wiki.blocks.list', ['list' => $list, 'embedded' => true])->render();
    }

    /**
     * {{recipe make=2542 needs=18925,12159x2,10835x50000000 lost=12159,10835 rate=45 mark=2542}}: the ingredients
     * (amount after "x"), which are lost when the upgrade fails ("all" for every one), the success chance (none =
     * always works) and an ingredient to highlight (the page's own item, under "Used to make").
     */
    private function recipeBlock(array $args): string
    {
        $make = isset($args['make']) && ctype_digit($args['make']) ? (int) $args['make'] : null;
        if ($make === null || !isset($args['needs'])) {
            return $this->problem('{{recipe}} needs make=<item id> and needs=<id>x<amount>,..., e.g. {{recipe make=2542 needs=18925,12159x2 rate=45}}.');
        }
        $needs = [];
        foreach (explode(',', $args['needs']) as $part) {
            if (preg_match('/^(\d+)(?:x(\d+))?$/i', trim($part), $m)) {
                $needs[] = ['id' => (int) $m[1], 'amount' => isset($m[2]) ? (int) $m[2] : 1];
            }
        }
        $lostAll = strtolower($args['lost'] ?? '') === 'all';
        $lost = $lostAll ? array_column($needs, 'id') : array_map('intval', array_filter(explode(',', $args['lost'] ?? ''), 'ctype_digit'));
        $rate = isset($args['rate']) && ctype_digit($args['rate']) ? min(100, (int) $args['rate']) : 100;
        $ids = array_merge([$make], array_column($needs, 'id'));
        $items = $this->data->items($ids)->reject(fn ($i) => $this->data->isHidden('item', $i->item_id));

        return view('wiki.blocks.recipe', [
            'make' => $make,
            'needs' => $needs,
            'lost' => $rate < 100 ? $lost : [],
            'rate' => $rate,
            'mark' => isset($args['mark']) && ctype_digit($args['mark']) ? (int) $args['mark'] : null,
            'items' => $items,
        ])->render();
    }

    /** The collection logs of an NPC, a box or key item, or one log by key; a problem note when there is none. */
    public function logBlock(?int $npcId, ?int $itemId, ?string $key): string
    {
        if ($npcId === null && $itemId === null && ($key === null || $key === '')) {
            return $this->problem('{{log}} needs npc=<id>, item=<box or key id> or key=<log key>, e.g. {{log npc=701}}.');
        }
        $logs = $this->data->collectionLogs($npcId, $npcId === null ? $itemId : null, $npcId === null && $itemId === null ? $key : null);
        if ($logs->isEmpty()) {
            $what = $npcId !== null ? "NPC {$npcId}" : ($itemId !== null ? "Item {$itemId}" : "Log \"{$key}\"");

            return $this->problem("{$what} has no collection log in the game data.");
        }
        $hidden = $this->data->hiddenIds('item');
        $html = '';
        foreach ($logs as $log) {
            $slots = array_values(array_filter($log->items, fn ($r) => !in_array($r['item'], $hidden, true)));
            $ids = array_merge(array_column($slots, 'item'), $log->reward ? [$log->reward['item']] : [], array_column($log->bonus, 'item'));
            $html .= view('wiki.blocks.collection-log', [
                'log' => $log,
                'slots' => $slots,
                'items' => $this->data->items($ids),
            ])->render();
        }

        return $html;
    }

    /** Every loot table of the item (its box, the chest its key opens), or a problem note when it has none. */
    public function lootBlock(int $itemId): string
    {
        $tables = $this->data->lootTables($itemId);
        if ($tables->isEmpty()) {
            return $this->problem("Item {$itemId} is not a loot box or chest key in the game data.");
        }
        $hidden = $this->data->hiddenIds('item');
        $html = '';
        foreach ($tables as $table) {
            $table->rewards = array_values(array_filter($table->rewards, fn ($r) => !in_array($r['item'], $hidden, true)));
            $html .= view('wiki.blocks.loot', [
                'table' => $table,
                'items' => $this->data->items(array_column($table->rewards, 'item')),
            ])->render();
        }

        return $html;
    }

    private function gone(string $what): string
    {
        return '<div class="wk-gone"><i class="fas fa-ghost" aria-hidden="true"></i> ' . e($what) . ' is no longer in the game (or hidden from the wiki).</div>';
    }

    private function problem(string $message): string
    {
        return '<div class="wk-problem"><i class="fas fa-triangle-exclamation" aria-hidden="true"></i> ' . e($message) . '</div>';
    }
}
