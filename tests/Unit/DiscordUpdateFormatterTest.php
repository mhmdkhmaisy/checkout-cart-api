<?php

namespace Tests\Unit;

use App\Services\Updates\DiscordUpdateFormatter;
use PHPUnit\Framework\TestCase;

/**
 * How an update becomes Discord webhook messages. Run: vendor/bin/phpunit
 */
class DiscordUpdateFormatterTest extends TestCase
{
    private const META = [
        'title' => 'Test Update',
        'category' => 'Game Update',
        'author' => 'Aragon Team',
        'url' => 'https://aragonrsps.com/updates/test-update',
        'base_url' => 'https://aragonrsps.com',
    ];

    private function build(array $blocks): array
    {
        return (new DiscordUpdateFormatter())->build($blocks, self::META);
    }

    private static function paragraph(string $text): array
    {
        return ['type' => 'paragraph', 'data' => ['text' => $text]];
    }

    private static function image(string $url, string $caption = ''): array
    {
        return ['type' => 'image', 'data' => ['url' => $url, 'caption' => $caption]];
    }

    private static function section(string $title, array $children, string $tag = 'NEW', string $color = 'orange'): array
    {
        return ['type' => 'custom_section', 'data' => compact('title', 'tag', 'color', 'children')];
    }

    /** All embeds across messages, in order. */
    private static function embeds(array $messages): array
    {
        return array_merge(...array_map(fn ($m) => $m['embeds'] ?? [], $messages));
    }

    public function testHeaderFirstFooterLastAndNoPings(): void
    {
        $messages = $this->build([self::paragraph('Hello @everyone')]);

        $this->assertCount(2, $messages);
        $this->assertStringStartsWith('📢 **New Update: Test Update**', $messages[0]['content']);
        $this->assertStringContainsString('**Category:** Game Update', $messages[0]['content']);
        $this->assertSame('Hello @everyone', $messages[0]['embeds'][0]['description']);
        $this->assertSame('🔗 **Read full update:** ' . self::META['url'], $messages[1]['content']);
        foreach ($messages as $m) {
            $this->assertSame(['parse' => []], $m['allowed_mentions']);
        }
    }

    public function testBlocksKeepTheirOrderAndShareMessages(): void
    {
        $messages = $this->build([
            self::paragraph('one'),
            self::image('/assets/updates/a.png', 'A'),
            self::paragraph('two'),
            ['type' => 'header', 'data' => ['text' => 'Second part', 'level' => 2]],
            self::paragraph('three'),
            self::section('Boss', [self::paragraph('four'), self::image('/assets/updates/b.png')]),
        ]);

        // Everything fits in the first message: one request, so Discord cannot reorder it.
        $this->assertCount(2, $messages);
        $embeds = $messages[0]['embeds'];
        $this->assertCount(4, $embeds);

        $this->assertSame('one', $embeds[0]['description']);
        $this->assertSame('https://aragonrsps.com/assets/updates/a.png', $embeds[0]['image']['url']);
        $this->assertSame('A', $embeds[0]['footer']['text']);

        // Text after an image goes in a new embed, so it stays below the image.
        $this->assertSame('two', $embeds[1]['description']);
        $this->assertArrayNotHasKey('title', $embeds[1]);

        $this->assertSame('Second part', $embeds[2]['title']);
        $this->assertSame('three', $embeds[2]['description']);

        $this->assertSame('[NEW] Boss', $embeds[3]['title']);
        $this->assertSame('four', $embeds[3]['description']);
        $this->assertSame(DiscordUpdateFormatter::COLORS['orange'], $embeds[3]['color']);
    }

    public function testTextAfterASectionGoesBackToTheDefaultColour(): void
    {
        $embeds = self::embeds($this->build([
            ['type' => 'patch_notes_section', 'data' => ['children' => [self::paragraph('fixes')]]],
            ['type' => 'alert', 'data' => ['type' => 'warning', 'message' => 'Restart at 12:00']],
        ]));

        $this->assertSame(DiscordUpdateFormatter::PATCH_NOTES_COLOR, $embeds[0]['color']);
        $this->assertSame('⚠️ Restart at 12:00', $embeds[1]['description']);
        $this->assertSame(DiscordUpdateFormatter::DEFAULT_COLOR, $embeds[1]['color']);
    }

    public function testImagesInARowBecomeOneGallery(): void
    {
        $messages = $this->build([
            self::paragraph('Look at these'),
            self::image('/a.png', 'First'),
            self::image('/b.png'),
            self::image('/c.png', 'Third'),
        ]);

        $embeds = $messages[0]['embeds'];
        $this->assertCount(3, $embeds);
        $this->assertSame('Look at these', $embeds[0]['description']);
        $this->assertSame('First · Third', $embeds[0]['footer']['text']);
        $urls = array_unique(array_column($embeds, 'url'));
        $this->assertCount(1, $urls, 'gallery embeds must share one url');
        $this->assertSame(['https://aragonrsps.com/a.png', 'https://aragonrsps.com/b.png', 'https://aragonrsps.com/c.png'],
            array_map(fn ($e) => $e['image']['url'], $embeds));
    }

    /**
     * Discord merges embeds that share a url into one gallery (keeping only the first one's text),
     * so a url may only be shared by the embeds of one gallery. Regression: sections with one image
     * each used to get the update link as url and were merged together.
     */
    public function testOnlyGalleryEmbedsShareAUrl(): void
    {
        $blocks = [];
        for ($i = 1; $i <= 6; $i++) {
            $images = $i % 2 ? [self::image("/s{$i}.png")] : [self::image("/s{$i}a.png"), self::image("/s{$i}b.png")];
            $blocks[] = self::section("Section {$i}", array_merge([self::paragraph("Text {$i}")], $images));
        }
        $blocks[] = self::paragraph('Loose text');
        $blocks[] = self::image('/loose.png');

        foreach ($this->build($blocks) as $message) {
            $byUrl = [];
            foreach ($message['embeds'] ?? [] as $embed) {
                if (isset($embed['url'])) {
                    $byUrl[$embed['url']][] = $embed;
                }
            }
            foreach ($byUrl as $url => $embeds) {
                $this->assertStringContainsString('gallery=', $url, 'only galleries carry a url');
                $this->assertCount(1, array_filter($embeds, fn ($e) => isset($e['title']) || isset($e['description'])),
                    "embeds sharing {$url} must be one gallery: only its first embed has text");
            }
        }

        // Every section title is still there, each with its own text.
        $embeds = self::embeds($this->build($blocks));
        foreach (range(1, 6) as $i) {
            $this->assertCount(1, array_filter($embeds, fn ($e) => ($e['title'] ?? '') === "[NEW] Section {$i}" && ($e['description'] ?? '') === "Text {$i}"));
        }
    }

    public function testMoreThanFourImagesStartASecondGallery(): void
    {
        $blocks = array_map(fn ($i) => self::image("/img{$i}.png"), range(1, 6));
        $embeds = self::embeds($this->build($blocks));

        $this->assertCount(6, $embeds);
        $this->assertCount(2, array_unique(array_column($embeds, 'url')));
        $this->assertSame($embeds[0]['url'], $embeds[3]['url']);
        $this->assertNotSame($embeds[3]['url'], $embeds[4]['url']);
    }

    public function testPackingRespectsDiscordLimitsAndNeverSplitsAGallery(): void
    {
        $blocks = [];
        for ($i = 1; $i <= 14; $i++) {
            $blocks[] = self::section("Section {$i}", [
                self::paragraph(str_repeat("Line {$i} with some text. ", 40)),
                self::image("/s{$i}a.png"),
                self::image("/s{$i}b.png"),
            ]);
        }
        $messages = $this->build($blocks);
        $formatter = new DiscordUpdateFormatter();

        $titles = [];
        foreach ($messages as $m) {
            $embeds = $m['embeds'] ?? [];
            $this->assertLessThanOrEqual(10, count($embeds));
            $this->assertLessThanOrEqual(6000, array_sum(array_map([$formatter, 'embedChars'], $embeds)));
            // A gallery's embeds all sit in the same message.
            foreach (array_count_values(array_filter(array_column($embeds, 'url'))) as $count) {
                $this->assertSame(2, $count);
            }
            foreach ($embeds as $e) {
                if (isset($e['title'])) {
                    $titles[] = $e['title'];
                }
            }
        }
        $this->assertSame(array_map(fn ($i) => "[NEW] Section {$i}", range(1, 14)), $titles);
    }

    public function testLongTextIsSplitWithCodeBlocksKeptClosed(): void
    {
        $code = "```\n" . implode("\n", array_fill(0, 400, 'some code line')) . "\n```";
        $embeds = self::embeds($this->build([self::paragraph($code)]));

        $this->assertGreaterThan(1, count($embeds));
        foreach ($embeds as $e) {
            $this->assertLessThanOrEqual(DiscordUpdateFormatter::MAX_DESCRIPTION, mb_strlen($e['description']));
            $this->assertSame(0, substr_count($e['description'], '```') % 2, 'every piece closes its code block');
        }
    }

    public function testParagraphFormatting(): void
    {
        $f = new DiscordUpdateFormatter();
        $this->assertSame(
            "## Drops\n• **Whip**\n  • nested `x`\n> quoted\nplain",
            $f->formatParagraph("## Drops\n- **Whip**\n  - nested `x`\n\n> quoted\nplain")
        );
    }

    public function testNarrowTableIsAMonospaceGrid(): void
    {
        $f = new DiscordUpdateFormatter();
        $text = $f->formatTable(['data' => [['Item', 'Price'], ['Abyssal whip', '2.5m'], ['Dragon claws', '40m']]]);

        $this->assertSame(
            "```\nItem         | Price\n-------------+------\nAbyssal whip | 2.5m\nDragon claws | 40m\n```",
            $text
        );
    }

    public function testWideTableBecomesAList(): void
    {
        $f = new DiscordUpdateFormatter();
        $text = $f->formatTable(['data' => [
            ['Boss', 'Location', 'Requirement', 'Unique drop'],
            ['Gorthak, The Ogre King', 'Orc Stronghold', "Warchief's Key", 'Omni Cape piece'],
            ['Arachnyx', 'Araxxi Lair', 'Brood Key', ''],
        ]]);

        $this->assertSame(
            "• **Gorthak, The Ogre King** — Location: Orc Stronghold · Requirement: Warchief's Key · Unique drop: Omni Cape piece\n"
            . "• **Arachnyx** — Location: Araxxi Lair · Requirement: Brood Key",
            $text
        );
    }

    public function testLegacyTableKeyStillWorks(): void
    {
        $f = new DiscordUpdateFormatter();
        $this->assertStringContainsString('A | B', $f->formatTable(['content' => [['A', 'B'], ['1', '2']], 'withHeadings' => true]));
    }

    public function testEmptyUpdateStillSendsHeaderAndLink(): void
    {
        $messages = $this->build([]);
        $this->assertCount(2, $messages);
        $this->assertArrayNotHasKey('embeds', $messages[0]);
    }
}
