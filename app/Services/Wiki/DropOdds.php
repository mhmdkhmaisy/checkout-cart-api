<?php

namespace App\Services\Wiki;

/**
 * Drop odds as the game server rolls them (remaster NPCDrops: getAllAlwaysDrops and the main-table loop), for
 * one entry at a drop rate bonus of D%. The JavaScript calculator (public/assets/wiki/drop-odds.js) is a copy of
 * this; keep both and tests/Unit/DropOddsTest.php in step.
 *
 * Per entry, `chance` is the table's own number (the server rolls 0..n and wins on 1):
 * - always (chance 0): every kill.
 * - extra ("separate"): its own roll every kill, 1 in (chance + 1), never helped by drop rate.
 * - main: with the effective bonus E (see the rules), the entry is guaranteed when floor(chance / (1 + E/100))
 *   is 1 or less (not on Elite NPCs); otherwise 1 in (floor(chance / (1 + E/100)) + 2), or 1 in (chance + 1)
 *   when E is 0. Elite NPCs: rares use E but are never better than 1 in 3, commons ignore it (at least 1 in 3).
 *
 * Rules (from the export): normal (E = D), none (E = 0), bondsOnly (E = D on bonds, else 0), elite.
 *
 * Not modelled (player-specific): pets such as the Crazy Pig, double drops, perks, the Well of Wealth, dry-streak
 * protection, and that the main table gives at most one item, tried rarest first.
 */
final class DropOdds
{
    /**
     * @return int|null the N of "1 in N"; null means every kill
     */
    public static function oneIn(string $rule, string $kind, int $chance, bool $rare = false, bool $bond = false, int $dropRate = 0): ?int
    {
        if ($kind === 'always' || $chance <= 0) {
            return null;
        }
        if ($kind === 'extra') {
            return $chance + 1;
        }

        $dropRate = max(0, $dropRate);

        if ($rule === 'elite') {
            $base = $rare ? self::adjusted($chance, $dropRate) : $chance;

            return max(2, $base) + 1;
        }

        $effective = match ($rule) {
            'none' => 0,
            'bondsOnly' => $bond ? $dropRate : 0,
            default => $dropRate,
        };

        // The server's "guaranteed by drop rate" pass (getAllAlwaysDrops). With no bonus a chance of 1 is
        // guaranteed too; tables whose drop rate is switched off skip this pass.
        if ($rule !== 'none' && ($rule !== 'bondsOnly' || $bond) && self::scaled($chance, $effective) <= 1) {
            return null;
        }

        return self::adjusted($chance, $effective) + 1;
    }

    /**
     * Rarity band of "1 in N", for colouring (same bands as drop-odds.js): always, common (1/25 or better),
     * uncommon (to 1/99), rare (to 1/999), very-rare.
     */
    public static function rarity(?int $oneIn): string
    {
        return match (true) {
            $oneIn === null => 'always',
            $oneIn <= 25 => 'common',
            $oneIn <= 99 => 'uncommon',
            $oneIn <= 999 => 'rare',
            default => 'very-rare',
        };
    }

    /** "Always", "1/2,501" */
    public static function format(?int $oneIn): string
    {
        return $oneIn === null ? 'Always' : '1/' . number_format($oneIn);
    }

    /** floor(chance / (1 + D/100)) */
    private static function scaled(int $chance, int $dropRate): int
    {
        return $dropRate > 0 ? (int) floor($chance / ($dropRate / 100 + 1)) : $chance;
    }

    /** The server's adjustedDr: scaled + 1 with a bonus, the plain chance without one. */
    private static function adjusted(int $chance, int $dropRate): int
    {
        return $dropRate > 0 ? self::scaled($chance, $dropRate) + 1 : $chance;
    }
}
