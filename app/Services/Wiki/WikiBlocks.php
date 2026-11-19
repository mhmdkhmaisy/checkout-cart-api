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

    private function gone(string $what): string
    {
        return '<div class="wk-gone"><i class="fas fa-ghost" aria-hidden="true"></i> ' . e($what) . ' is no longer in the game (or hidden from the wiki).</div>';
    }

    private function problem(string $message): string
    {
        return '<div class="wk-problem"><i class="fas fa-triangle-exclamation" aria-hidden="true"></i> ' . e($message) . '</div>';
    }
}
