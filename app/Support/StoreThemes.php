<?php

namespace App\Support;

use App\Models\StoreSale;

/**
 * Store sale themes (docs/discounts-plan.md, section 5). A fixed list in code: each theme is a look (colours, icon,
 * optional falling effect), not data. `custom` uses the sale's own accent colour.
 *
 *  accent   main colour (sale price, tags, countdown)
 *  accent2  second colour of the banner gradient
 *  bg       banner background
 *  ink      text colour on an accent-coloured surface
 *  effect   null | snow | leaves | confetti | embers (drawn in the banner by public/assets/store/sale-effects.js)
 */
final class StoreThemes
{
    public const THEMES = [
        'black_friday' => [
            'label' => 'Black Friday', 'icon' => 'fa-tags', 'headline' => 'BLACK FRIDAY',
            'subtitle' => 'The biggest sale of the year.',
            'accent' => '#f5c542', 'accent2' => '#7a5a00', 'bg' => '#0b0b0d', 'ink' => '#140d05', 'effect' => null,
        ],
        'cyber_monday' => [
            'label' => 'Cyber Monday', 'icon' => 'fa-bolt', 'headline' => 'CYBER MONDAY',
            'subtitle' => 'One day only.',
            'accent' => '#22d3ee', 'accent2' => '#7c3aed', 'bg' => '#070b1a', 'ink' => '#041018', 'effect' => null,
        ],
        'winter' => [
            'label' => 'Winter', 'icon' => 'fa-snowflake', 'headline' => 'WINTER SALE',
            'subtitle' => 'Warm up with cold-weather deals.',
            'accent' => '#9fd8ff', 'accent2' => '#2563eb', 'bg' => '#0a1424', 'ink' => '#06121f', 'effect' => 'snow',
        ],
        'christmas' => [
            'label' => 'Christmas', 'icon' => 'fa-gift', 'headline' => 'CHRISTMAS SALE',
            'subtitle' => 'Gifts for every adventurer.',
            'accent' => '#f2c14e', 'accent2' => '#1f7a3a', 'bg' => '#1a0a0c', 'ink' => '#1a0a0c', 'effect' => 'snow',
        ],
        'new_year' => [
            'label' => 'New Year', 'icon' => 'fa-champagne-glasses', 'headline' => 'NEW YEAR SALE',
            'subtitle' => 'Start the year strong.',
            'accent' => '#ffd56b', 'accent2' => '#b4237d', 'bg' => '#0d0a1a', 'ink' => '#1a1205', 'effect' => 'confetti',
        ],
        'spring' => [
            'label' => 'Spring', 'icon' => 'fa-seedling', 'headline' => 'SPRING SALE',
            'subtitle' => 'Fresh deals are in bloom.',
            'accent' => '#8ee08a', 'accent2' => '#d9579b', 'bg' => '#0b1a10', 'ink' => '#08170b', 'effect' => null,
        ],
        'easter' => [
            'label' => 'Easter', 'icon' => 'fa-egg', 'headline' => 'EASTER SALE',
            'subtitle' => 'Hunt down the best deals.',
            'accent' => '#f9a8d4', 'accent2' => '#7c6cf0', 'bg' => '#140f1f', 'ink' => '#1f0a16', 'effect' => 'confetti',
        ],
        'summer' => [
            'label' => 'Summer', 'icon' => 'fa-sun', 'headline' => 'SUMMER SALE',
            'subtitle' => 'Hot deals all season.',
            'accent' => '#ffb347', 'accent2' => '#e2412b', 'bg' => '#1a0f05', 'ink' => '#1a0f05', 'effect' => 'embers',
        ],
        'fall' => [
            'label' => 'Fall', 'icon' => 'fa-leaf', 'headline' => 'FALL SALE',
            'subtitle' => 'Harvest season savings.',
            'accent' => '#f08a24', 'accent2' => '#8b2e0b', 'bg' => '#170c05', 'ink' => '#170c05', 'effect' => 'leaves',
        ],
        'halloween' => [
            'label' => 'Halloween', 'icon' => 'fa-ghost', 'headline' => 'HALLOWEEN SALE',
            'subtitle' => 'Frighteningly good deals.',
            'accent' => '#ff7a18', 'accent2' => '#6d28d9', 'bg' => '#0c0710', 'ink' => '#120802', 'effect' => 'embers',
        ],
        'anniversary' => [
            'label' => 'Anniversary', 'icon' => 'fa-crown', 'headline' => 'ANNIVERSARY SALE',
            'subtitle' => 'Celebrating another year of Aragon.',
            'accent' => '#e2b65c', 'accent2' => '#c41e3a', 'bg' => '#120a0b', 'ink' => '#140d05', 'effect' => 'confetti',
        ],
        'custom' => [
            'label' => 'Custom', 'icon' => 'fa-percent', 'headline' => 'STORE SALE',
            'subtitle' => 'Limited-time prices.',
            'accent' => '#e2b65c', 'accent2' => '#c41e3a', 'bg' => '#101014', 'ink' => '#140d05', 'effect' => null,
        ],
    ];

    public static function keys(): array
    {
        return array_keys(self::THEMES);
    }

    public static function get(?string $key): array
    {
        return self::THEMES[$key] ?? self::THEMES['custom'];
    }

    /** The theme of a sale with its own headline, subtitle and accent colour applied. */
    public static function forSale(StoreSale $sale): array
    {
        $theme = self::get($sale->theme);
        $theme['key'] = array_key_exists($sale->theme, self::THEMES) ? $sale->theme : 'custom';
        if ($sale->accent_color) {
            $theme['accent'] = $sale->accent_color;
        }
        $theme['headline'] = $sale->headline ?: $theme['headline'];
        $theme['subtitle'] = $sale->subtitle ?? $theme['subtitle'];

        return $theme;
    }
}
