<?php

namespace Tests\Unit;

use App\Services\Wiki\WikiUpkeep;
use PHPUnit\Framework\TestCase;

/** What the review queue thinks a page refers to (WikiUpkeep::references); must match WikiMarkup's syntax. */
class WikiReferencesTest extends TestCase
{
    public function test_links_and_blocks(): void
    {
        $text = "See [[Bandos Guide]], [[bandos guide|again]], [[npc:3224]], [[ item : 16629 | hood ]] and [[npc:3224|twice]].\n"
            . "{{drops npc=50}}\n"
            . "  {{infobox item=7 }}\n"
            . "{{list name=pets}}\n"
            . "Inline {{drops npc=99}} is not a block.\n"
            . "[[]] and [[|label]] are nothing.";

        $refs = WikiUpkeep::references($text);

        $this->assertSame([3224, 50], $refs['npc']);
        $this->assertSame([16629, 7], $refs['item']);
        $this->assertSame(['Bandos Guide', 'bandos guide'], $refs['titles']);
    }

    public function test_empty_text(): void
    {
        $this->assertSame(['npc' => [], 'item' => [], 'titles' => []], WikiUpkeep::references(''));
    }
}
