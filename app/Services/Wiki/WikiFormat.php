<?php

namespace App\Services\Wiki;

/** Display helpers shared by the wiki blocks in both designs. */
final class WikiFormat
{
    public const RULES = [
        'normal' => 'Drop rate applies.',
        'none' => 'Drop rate does not apply to this table.',
        'bondsOnly' => 'Drop rate only applies to bonds.',
        'elite' => 'Elite zone: drop rate only helps rare drops, and never past 1 in 3.',
    ];

    public const BONUS_GROUPS = [
        'Attack' => ['attack_stab' => 'Stab', 'attack_slash' => 'Slash', 'attack_crush' => 'Crush', 'attack_magic' => 'Magic', 'attack_range' => 'Ranged'],
        'Defence' => ['defence_stab' => 'Stab', 'defence_slash' => 'Slash', 'defence_crush' => 'Crush', 'defence_magic' => 'Magic', 'defence_range' => 'Ranged', 'defence_summoning' => 'Summoning'],
        'Other' => ['strength' => 'Strength', 'ranged_strength' => 'Ranged str.', 'magic_damage' => 'Magic dmg', 'prayer' => 'Prayer'],
        'Absorb' => ['absorb_melee' => 'Melee', 'absorb_magic' => 'Magic', 'absorb_ranged' => 'Ranged'],
    ];

    public const SLOTS = [
        'FULL_HELMET' => 'Head (full helm)', 'HAT' => 'Head', 'FULL_MASK' => 'Head (mask)', 'PLATEBODY' => 'Body (platebody)',
        'BODY' => 'Body', 'LEGS' => 'Legs', 'GLOVES' => 'Hands', 'BOOTS' => 'Feet', 'CAPE' => 'Cape', 'AMULET' => 'Neck',
        'RING' => 'Ring', 'SHIELD' => 'Shield', 'ARROWS' => 'Ammo (quiver)', 'AURA' => 'Aura', 'PET' => 'Pet', 'WEAPON' => 'Weapon',
    ];

    private static array $iconCache = [];

    /** URL of the item's 32x32 sprite, or null when public/assets/items has none yet (icon export is later work). */
    public static function icon(int $itemId): ?string
    {
        return self::$iconCache[$itemId] ??= is_file(public_path("assets/items/{$itemId}.png"))
            ? asset("assets/items/{$itemId}.png")
            : null;
    }

    private static array $smallCache = [];

    /**
     * URL of the item's 64x64 render (public/assets/wiki/images/items/small/<id>.png, made from the big render by the
     * remaster repo's tools/wiki-export/thumbs.py), used in tables when the item has no 32x32 sprite; null if none.
     */
    public static function smallRender(int $itemId): ?string
    {
        return self::$smallCache[$itemId] ??= self::versioned("assets/wiki/images/items/small/{$itemId}.png");
    }

    private static array $renderCache = [];

    /**
     * URL of a large transparent render of an NPC or item (public/assets/wiki/images/npcs|items/<id>.png),
     * shown in its infobox; null when none has been exported yet.
     */
    public static function render(string $type, int $id): ?string
    {
        $dir = $type === 'npc' ? 'npcs' : 'items';

        return self::$renderCache["{$dir}/{$id}"] ??= self::versioned("assets/wiki/images/{$dir}/{$id}.png");
    }

    /**
     * asset() URL of a public file with ?v=<modified time>, so a re-rendered image (same file name) is not served
     * from browsers' caches; null when the file doesn't exist.
     */
    private static function versioned(string $path): ?string
    {
        $file = public_path($path);

        return is_file($file) ? asset($path) . '?v=' . filemtime($file) : null;
    }

    /** "6 ticks (3.6 s)" */
    public static function ticks(int $ticks): string
    {
        $seconds = rtrim(rtrim(number_format($ticks * 0.6, 1), '0'), '.');

        return $ticks . ' ' . ($ticks === 1 ? 'tick' : 'ticks') . " ({$seconds} s)";
    }

    public static function quantity(int $min, int $max): string
    {
        return $min === $max ? number_format($min) : number_format($min) . '–' . number_format($max);
    }

    public static function signed(int $value): string
    {
        return $value > 0 ? '+' . number_format($value) : number_format($value);
    }

    /**
     * The item's special stats, shown in the infobox: label => [value, Font Awesome icon, short explanation, tone class].
     * Empty when the item has none.
     */
    public static function specialStats(object $item): array
    {
        return array_filter([
            'Drop rate' => $item->drop_rate ? [self::signed($item->drop_rate) . '%', 'clover', 'Better odds on drop tables while worn', 'is-luck'] : null,
            'Double drops' => $item->double_drop ? [$item->double_drop . '%', 'clone', 'Chance a kill drops its loot twice', 'is-luck'] : null,
            'Crit chance' => $item->crit_chance ? [self::signed($item->crit_chance) . '%', 'crosshairs', 'Chance a hit is critical', 'is-power'] : null,
            'Crit damage' => $item->crit_damage ? [self::signed($item->crit_damage) . '%', 'burst', 'Extra damage on critical hits', 'is-power'] : null,
            'Area of effect' => $item->aoe ? [$item->aoe . ' ' . ((int) $item->aoe === 1 ? 'tile' : 'tiles'), 'bullseye', 'Each attack also hits monsters in this radius', 'is-reach'] : null,
            'Hits per attack' => $item->hit_count > 1 ? [$item->hit_count . '×', 'bolt', 'Number of hits each attack deals', 'is-reach'] : null,
        ]);
    }

    public static function slot(?string $slot): ?string
    {
        return $slot ? (self::SLOTS[$slot] ?? ucfirst(strtolower(str_replace('_', ' ', $slot)))) : null;
    }
}
