<?php

namespace Tests\Unit;

use App\Services\Wiki\DropOdds;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Expected values worked out by hand from the remaster server's NPCDrops (see DropOdds). Run: vendor/bin/phpunit
 * The same cases are checked against public/assets/wiki/drop-odds.js by tests/Unit/drop-odds.test.mjs.
 */
class DropOddsTest extends TestCase
{
    /** The shared cases in drop-odds-cases.json (also run against the JavaScript copy). */
    public static function cases(): array
    {
        $json = json_decode(file_get_contents(__DIR__ . '/drop-odds-cases.json'), true, 512, JSON_THROW_ON_ERROR);

        return array_map(fn (array $c) => [
            $c['rule'], $c['kind'], $c['chance'], $c['rare'], $c['bond'], $c['dropRate'], $c['oneIn'],
        ], $json['cases']);
    }

    #[DataProvider('cases')]
    public function testOneIn(string $rule, string $kind, int $chance, bool $rare, bool $bond, int $rate, ?int $expected): void
    {
        $this->assertSame($expected, DropOdds::oneIn($rule, $kind, $chance, $rare, $bond, $rate));
    }

    public function testFormat(): void
    {
        $this->assertSame('Always', DropOdds::format(null));
        $this->assertSame('1/2,501', DropOdds::format(2501));
    }

    /** Colour bands of the odds cell; drop-odds.js uses the same limits. */
    public function test_rarity_bands(): void
    {
        $this->assertSame('always', DropOdds::rarity(null));
        $this->assertSame('common', DropOdds::rarity(25));
        $this->assertSame('uncommon', DropOdds::rarity(26));
        $this->assertSame('uncommon', DropOdds::rarity(99));
        $this->assertSame('rare', DropOdds::rarity(100));
        $this->assertSame('rare', DropOdds::rarity(999));
        $this->assertSame('very-rare', DropOdds::rarity(1000));
    }
}
