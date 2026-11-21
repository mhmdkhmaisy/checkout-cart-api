<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * The rewards of a loot box (kind "box", item_id = the box), a key chest (kind "chest", item_id = the key) or a
 * goodiebag (kind "goodiebag": a board of 20 hidden rewards, the player picks one; rewards listed once each), from one
 * wiki data import. rewards: [{item, name, amount, amount_max (null unless a range), rarity, group}], group "common" or "rare" (the Chest Opener's lists).
 */
class WikiLootTable extends Model
{
    public $timestamps = false;

    protected $guarded = [];

    protected $casts = [
        'rewards' => 'array',
    ];

    /** Rarity names in the game's order, with the colour the box window draws them in (LootboxInterfaceManager). */
    public const RARITIES = [
        'Common' => '#C0C0C0',
        'Uncommon' => '#00FF00',
        'Rare' => '#0080FF',
        'Epic' => '#8000FF',
        'Legendary' => '#FFA500',
    ];

    /** Card pack card rarities (edoem/cardpacks), in the pack's order from lowest to highest, with their card colours. */
    public const CARD_RARITIES = [
        'Bronze' => '#CD7F32',
        'Silver' => '#C8D0D8',
        'Gold' => '#FFC83D',
        'Diamond' => '#7FE3FF',
    ];

    /** Colours the game gives rarity names other than the five above (picked by the name's hash, see colour()). */
    private const OTHER_COLOURS = ['#FF3B5C', '#20E0D0', '#FF60D0', '#FFE040', '#90A0FF', '#B0FF40', '#FF7A30', '#40C0FF'];

    /** The colour of a rarity name, as LootboxInterfaceManager::getColorForRarity picks it. */
    public static function colour(string $rarity): string
    {
        foreach (self::RARITIES + self::CARD_RARITIES as $name => $colour) {
            if (strcasecmp($name, $rarity) === 0) {
                return $colour;
            }
        }

        $n = count(self::OTHER_COLOURS);

        return self::OTHER_COLOURS[((self::javaHash(strtolower($rarity)) % $n) + $n) % $n]; // Math.floorMod
    }

    /** Java's String.hashCode (signed 32-bit). Rarity names are ASCII, so bytes equal UTF-16 units. */
    private static function javaHash(string $s): int
    {
        $h = 0;
        foreach (unpack('C*', $s) ?: [] as $c) {
            $h = (31 * $h + $c) & 0xFFFFFFFF;
        }

        return $h >= 0x80000000 ? $h - 0x100000000 : $h;
    }

    /** Rarity sort position: the five game rarities first in order, other names after. */
    public static function rank(string $rarity): int
    {
        $i = array_search(strtolower($rarity), array_map('strtolower', array_keys(self::RARITIES + self::CARD_RARITIES)), true);

        return $i === false ? 99 : $i;
    }
}
