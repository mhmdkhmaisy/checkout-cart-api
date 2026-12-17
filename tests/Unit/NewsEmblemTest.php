<?php

namespace Tests\Unit;

use App\Models\Update;
use App\Support\NewsEmblem;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class NewsEmblemTest extends TestCase
{
    /** Real post titles from the live site, plus the fallbacks. */
    public static function posts(): array
    {
        return [
            ["Winter Update: The Gingerbread Grove, Evil Gingerbread and Santa's Wheel", null, true, 'winter'],
            ['The Winter Event: The Polar Storm, Evil Grinch and Drunk Santa', null, false, 'winter'],
            ['Thanksgiving Update: Harvest Hollow', null, true, 'harvest'],
            ['Elder Zarathos & Halloween Box!', null, false, 'halloween'],
            ['Pirate Treasure Hunt, New Summer Global Boss & Isle of the Lost Souls!', null, false, 'summer'],
            ['Elite Bosses, BIS Omni Accessories & Scrapjack', null, true, 'boss'],
            ['Plugins, HD Graphics & the Elite Zones', null, true, 'download'],
            ['Player Feedback - Small QoL Update!', null, false, 'fix'],
            ['Master Wanderer Tasks & Fused Legendary Pets!', null, false, 'pet'],
            ['NEW Omni Gear & Weapons', null, false, 'armour'],
            ['ARAGON LEAGUES — LIMITED TIME GAME MODE', null, false, 'trophy'],
            ['Currency Pouch Expansion', null, false, 'store'],
            ['Something else', 'Event', true, 'event'],
            ['Something else', null, true, 'download'],
            ['Something else', null, false, 'forge'],
        ];
    }

    /** @dataProvider posts */
    #[DataProvider('posts')]
    public function test_picks_a_fitting_emblem(string $title, ?string $category, bool $client, string $expected): void
    {
        $post = new Update(['title' => $title, 'category' => $category, 'client_update' => $client]);

        $this->assertSame($expected, NewsEmblem::for($post));
        $this->assertFileExists(__DIR__ . "/../../public/assets/reforged/emblems/$expected.svg");
    }

    public function test_every_emblem_has_a_file(): void
    {
        foreach (array_keys((new \ReflectionClass(NewsEmblem::class))->getConstant('WORDS')) as $name) {
            $this->assertFileExists(__DIR__ . "/../../public/assets/reforged/emblems/$name.svg");
        }
    }
}
