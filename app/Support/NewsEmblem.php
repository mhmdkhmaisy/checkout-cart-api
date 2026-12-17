<?php

namespace App\Support;

use App\Models\Update;

/**
 * Picks the Reforged emblem (public/assets/reforged/emblems/<name>.svg) that fits a news post,
 * from the words in its title, then its category. First match wins, so the seasons come first.
 */
class NewsEmblem
{
    /** Emblem => whole words (a trailing * matches any ending). */
    private const WORDS = [
        'winter' => 'winter|christmas|xmas|snow*|santa*|advent|krampus|grinch',
        'halloween' => 'halloween|hween|pumpkin*|spooky',
        'harvest' => 'thanksgiving|harvest|turkey*|autumn',
        'summer' => 'summer|beach',
        'boss' => 'boss*|titan*|giant|colossus|dragon|wyrm|slayer*|raid|raids|tomb|lair',
        'fix' => 'fix*|hotfix*|bug*|maintenance|balance|rebalance*|feedback|qol|quality of life|stability|performance',
        'pet' => 'pet|pets',
        'trophy' => 'league*|trophy|trophies|bingo|battle pass|collection log*|hiscores|leaderboard*|winner*|tournament',
        'store' => 'store|sale|donat*|webstore|discount*|currency|pouch',
        'download' => 'client|launcher|plugin*|hd|graphics|download',
        'armour' => 'gear|armou?r|weapon*|set|sets|accessor*|crown',
        'event' => 'event*|double xp|bonus|weekend|season*|campaign|anniversary|easter',
        'guide' => 'guide*|wiki|tutorial|tasks?',
        'community' => 'community|clan*|discord|staff|poll',
        'horn' => 'announcement*|announcing|news|notice',
    ];

    public static function for(?Update $update): string
    {
        if ($update === null) {
            return 'forge';
        }

        return self::match((string) $update->title)
            ?? self::match((string) $update->category)
            ?? ($update->client_update ? 'download' : 'forge');
    }

    public static function match(string $text): ?string
    {
        foreach (self::WORDS as $emblem => $words) {
            if (preg_match('/\b(?:' . str_replace('*', '\w*', $words) . ')\b/iu', $text)) {
                return $emblem;
            }
        }

        return null;
    }
}
