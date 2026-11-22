<?php

namespace App\Services\Updates;

/**
 * Turns an update's block JSON into the ordered list of Discord webhook messages to send.
 *
 * Pure PHP (no Laravel calls) so it can be unit tested; URLs are passed in.
 *
 * Layout rules:
 *  - The whole post is a sequence of embeds, packed into as few messages as possible
 *    (max 10 embeds and 6000 embed characters per message). Inside one message Discord
 *    keeps the embeds in order, and messages are sent one by one with ?wait=true.
 *  - A top-level header / osrs_header, a section, or a separator starts a new embed.
 *    Text blocks are added to the current embed's description.
 *  - An image goes at the bottom of the current embed. Text that follows an image starts a
 *    new (untitled) embed, so the text never jumps above the image.
 *  - Images in a row (up to 4) become one gallery: embeds sharing the same `url`, which
 *    Discord shows as an image grid. A gallery is never split across messages.
 *  - The first message carries the header text, the last one the "Read full update" link.
 */
class DiscordUpdateFormatter
{
    public const MAX_CONTENT = 2000;
    public const MAX_DESCRIPTION = 4096;
    public const MAX_TITLE = 256;
    public const MAX_FOOTER = 2048;
    public const MAX_EMBEDS_PER_MESSAGE = 10;
    public const MAX_EMBED_CHARS_PER_MESSAGE = 6000;
    public const MAX_GALLERY_IMAGES = 4;

    /** Description budget per embed, kept below Discord's limit for safety. */
    private const DESCRIPTION_BUDGET = 4000;

    /** Widest table drawn as a monospace grid; wider tables become a list. */
    public const TABLE_GRID_MAX_WIDTH = 56;
    private const TABLE_CELL_MAX_WIDTH = 24;

    /** Embed colours: same palette as the website's custom sections. */
    public const COLORS = [
        'primary' => 0xC41E3A,
        'gold' => 0xD4A574,
        'blue' => 0x3B82F6,
        'green' => 0x22C55E,
        'purple' => 0xA855F7,
        'orange' => 0xFF6B35,
    ];

    public const DEFAULT_COLOR = 0xD4A574;      // gold: text outside sections
    public const PATCH_NOTES_COLOR = 0xE74C3C;  // red: patch notes section

    private const SECTION_TYPES = ['custom_section', 'patch_notes_section'];

    /** @var array<int, array> embeds built so far, each with internal keys '_group' and '_images' */
    private array $embeds = [];
    private ?array $current = null;
    private int $galleryCounter = 0;
    private string $updateUrl = '';
    private string $baseUrl = '';

    /**
     * @param array  $blocks    top-level blocks of the update (content['blocks'])
     * @param array  $meta      title, category, author, url (public update page), base_url (site root for relative image paths)
     * @return array<int, array> webhook payloads, in send order
     */
    public function build(array $blocks, array $meta): array
    {
        $this->embeds = [];
        $this->current = null;
        $this->galleryCounter = 0;
        $this->updateUrl = (string) ($meta['url'] ?? '');
        $this->baseUrl = rtrim((string) ($meta['base_url'] ?? ''), '/');

        foreach ($blocks as $block) {
            if (is_array($block)) {
                $this->addTopLevelBlock($block);
            }
        }
        $this->closeEmbed();

        $messages = $this->pack($this->header($meta));

        if ($this->updateUrl !== '') {
            $messages[] = ['content' => "🔗 **Read full update:** {$this->updateUrl}"];
        }

        return array_map(fn (array $m) => $m + ['allowed_mentions' => ['parse' => []]], $messages);
    }

    // ── Header ──────────────────────────────────────────────────────────

    private function header(array $meta): string
    {
        $header = '📢 **New Update: ' . ($meta['title'] ?? 'Update') . '**';
        if (!empty($meta['category'])) {
            $header .= "\n**Category:** {$meta['category']}";
        }
        if (!empty($meta['author'])) {
            $header .= "\n**Author:** {$meta['author']}";
        }

        return $this->truncate($header, self::MAX_CONTENT);
    }

    // ── Walking blocks ──────────────────────────────────────────────────

    private function addTopLevelBlock(array $block): void
    {
        $type = $block['type'] ?? 'paragraph';
        $data = is_array($block['data'] ?? null) ? $block['data'] : [];

        switch ($type) {
            case 'custom_section':
                $this->closeEmbed();
                $title = trim((string) ($data['title'] ?? ''));
                $tag = trim((string) ($data['tag'] ?? ''));
                $this->openEmbed(
                    $tag !== '' ? "[{$tag}] " . ($title !== '' ? $title : 'Section') : ($title !== '' ? $title : 'Section'),
                    self::COLORS[$data['color'] ?? 'primary'] ?? self::COLORS['primary']
                );
                $this->addChildren($data['children'] ?? []);
                $this->closeEmbed();
                return;

            case 'patch_notes_section':
                $this->closeEmbed();
                $this->openEmbed('🔧 PATCH NOTES', self::PATCH_NOTES_COLOR);
                $this->addChildren($data['children'] ?? []);
                $this->closeEmbed();
                return;

            case 'header':
                $this->closeEmbed();
                $this->openEmbed(strip_tags((string) ($data['text'] ?? '')), self::DEFAULT_COLOR);
                return;

            case 'osrs_header':
                $this->closeEmbed();
                $this->openEmbed(strip_tags((string) ($data['header'] ?? '')), self::DEFAULT_COLOR);
                if (!empty($data['subheader'])) {
                    $this->addText('*' . strip_tags((string) $data['subheader']) . '*');
                }
                return;

            case 'separator':
                $this->closeEmbed();
                return;

            default:
                $this->addContentBlock($type, $data);
        }
    }

    private function addChildren($children): void
    {
        if (!is_array($children)) {
            return;
        }
        foreach ($children as $child) {
            if (!is_array($child)) {
                continue;
            }
            $type = $child['type'] ?? 'paragraph';
            // Sections never nest; a header inside a section stays inside it as bold text.
            if (in_array($type, self::SECTION_TYPES, true) || $type === 'separator') {
                continue;
            }
            $this->addContentBlock($type, is_array($child['data'] ?? null) ? $child['data'] : []);
        }
    }

    private function addContentBlock(string $type, array $data): void
    {
        if ($type === 'image') {
            $url = (string) ($data['url'] ?? ($data['file']['url'] ?? ''));
            if ($url !== '') {
                $this->addImage($this->absoluteUrl($url), trim(strip_tags((string) ($data['caption'] ?? ''))));
            }
            return;
        }

        $text = $this->blockToText($type, $data);
        if ($text !== '') {
            $this->addText($text);
        }
    }

    // ── Embed building ──────────────────────────────────────────────────

    private function openEmbed(string $title, int $color): void
    {
        $this->current = [
            'title' => $this->truncate(trim($title), self::MAX_TITLE),
            'color' => $color,
            'description' => '',
            '_images' => [],   // [ ['url' => ..., 'caption' => ...], ... ] → gallery
        ];
    }

    /** Untitled embed that continues the current one (same colour). */
    private function continueEmbed(): void
    {
        $color = $this->current['color'] ?? self::DEFAULT_COLOR;
        $this->closeEmbed();
        $this->openEmbed('', $color);
    }

    private function addText(string $text): void
    {
        if ($this->current === null) {
            // Text outside any section or header (e.g. right after a section) uses the default colour.
            $this->openEmbed('', self::DEFAULT_COLOR);
        } elseif (!empty($this->current['_images'])) {
            // Text after an image must not move above it.
            $this->continueEmbed();
        }

        foreach ($this->splitText($text, self::DESCRIPTION_BUDGET) as $i => $piece) {
            $joined = $this->current['description'] === '' ? $piece : $this->current['description'] . "\n\n" . $piece;
            if (mb_strlen($joined) > self::DESCRIPTION_BUDGET) {
                $this->continueEmbed();
                $joined = $piece;
            }
            $this->current['description'] = $joined;
        }
    }

    private function addImage(string $url, string $caption): void
    {
        if ($this->current === null) {
            $this->openEmbed('', self::DEFAULT_COLOR);
        } elseif (count($this->current['_images']) >= self::MAX_GALLERY_IMAGES) {
            $this->continueEmbed();
        }

        $this->current['_images'][] = ['url' => $url, 'caption' => $caption];
    }

    /** Finishes the current embed and turns its images into one embed or a gallery group. */
    private function closeEmbed(): void
    {
        if ($this->current === null) {
            return;
        }

        $embed = $this->current;
        $this->current = null;
        $images = $embed['_images'];
        unset($embed['_images']);

        if ($embed['title'] === '') {
            unset($embed['title']);
        }
        if ($embed['description'] === '') {
            unset($embed['description']);
        }

        if (empty($images)) {
            if (isset($embed['title']) || isset($embed['description'])) {
                $this->embeds[] = $embed + ['_group' => null];
            }
            return;
        }

        $embed['image'] = ['url' => $images[0]['url']];
        $captions = array_values(array_filter(array_column($images, 'caption'), fn ($c) => $c !== ''));
        if ($captions) {
            $embed['footer'] = ['text' => $this->truncate(implode(' · ', $captions), self::MAX_FOOTER)];
        }

        if (count($images) === 1) {
            // No `url` here: Discord merges every embed in a message that shares a url into one
            // image gallery (dropping the text of all but the first), so only galleries get one.
            $this->embeds[] = $embed + ['_group' => null];
            return;
        }

        // Gallery: Discord merges embeds that share the same url into one image grid.
        $group = ++$this->galleryCounter;
        $galleryUrl = $this->galleryUrl($group);
        $embed['url'] = $galleryUrl;
        $this->embeds[] = $embed + ['_group' => $group];

        foreach (array_slice($images, 1) as $image) {
            $this->embeds[] = [
                'url' => $galleryUrl,
                'color' => $embed['color'],
                'image' => ['url' => $image['url']],
                '_group' => $group,
            ];
        }
    }

    private function galleryUrl(int $group): string
    {
        $base = $this->updateUrl !== '' ? $this->updateUrl : 'https://discord.com';
        return $base . (str_contains($base, '?') ? '&' : '?') . 'gallery=' . $group;
    }

    // ── Packing embeds into messages ────────────────────────────────────

    private function pack(string $headerContent): array
    {
        // Units that must stay in one message: a single embed, or a whole gallery.
        $units = [];
        foreach ($this->embeds as $embed) {
            $group = $embed['_group'];
            unset($embed['_group']);
            $last = array_key_last($units);
            if ($group !== null && $last !== null && $units[$last]['group'] === $group) {
                $units[$last]['embeds'][] = $embed;
            } else {
                $units[] = ['group' => $group, 'embeds' => [$embed]];
            }
        }

        $messages = [];
        $currentEmbeds = [];
        $currentChars = 0;

        foreach ($units as $unit) {
            $chars = array_sum(array_map([$this, 'embedChars'], $unit['embeds']));
            $fits = count($currentEmbeds) + count($unit['embeds']) <= self::MAX_EMBEDS_PER_MESSAGE
                && $currentChars + $chars <= self::MAX_EMBED_CHARS_PER_MESSAGE;

            if (!$fits && $currentEmbeds) {
                $messages[] = ['embeds' => $currentEmbeds];
                $currentEmbeds = [];
                $currentChars = 0;
            }
            array_push($currentEmbeds, ...$unit['embeds']);
            $currentChars += $chars;
        }
        if ($currentEmbeds) {
            $messages[] = ['embeds' => $currentEmbeds];
        }

        if ($messages) {
            $messages[0] = ['content' => $headerContent] + $messages[0];
        } else {
            $messages[] = ['content' => $headerContent];
        }

        return $messages;
    }

    /** Characters Discord counts toward the 6000 per-message embed limit. */
    public function embedChars(array $embed): int
    {
        return mb_strlen($embed['title'] ?? '')
            + mb_strlen($embed['description'] ?? '')
            + mb_strlen($embed['footer']['text'] ?? '')
            + mb_strlen($embed['author']['name'] ?? '');
    }

    // ── Block → Discord markdown ────────────────────────────────────────

    public function blockToText(string $type, array $data): string
    {
        switch ($type) {
            case 'header':
                // Only reached inside sections (top-level headers start a new embed).
                $level = (int) ($data['level'] ?? 2);
                return str_repeat('#', max(1, min($level, 3))) . ' ' . strip_tags((string) ($data['text'] ?? ''));

            case 'paragraph':
                return $this->formatParagraph((string) ($data['text'] ?? ''));

            case 'list':
                $items = is_array($data['items'] ?? null) ? $data['items'] : [];
                $ordered = ($data['style'] ?? 'unordered') === 'ordered';
                $lines = [];
                foreach (array_values($items) as $i => $item) {
                    $item = is_array($item) ? ($item['content'] ?? '') : $item;
                    $lines[] = ($ordered ? ($i + 1) . '.' : '•') . ' ' . strip_tags((string) $item);
                }
                return implode("\n", $lines);

            case 'code':
                $code = str_replace('```', "``\u{200B}`", (string) ($data['code'] ?? ''));
                return $code === '' ? '' : "```\n{$code}\n```";

            case 'alert':
                $icons = ['info' => 'ℹ️', 'warning' => '⚠️', 'success' => '✅', 'danger' => '❌'];
                $message = trim((string) ($data['message'] ?? ''));
                return $message === '' ? '' : ($icons[$data['type'] ?? 'info'] ?? 'ℹ️') . ' ' . $message;

            case 'callout':
                $icons = ['info' => 'ℹ️', 'tip' => '💡', 'warning' => '⚠️', 'important' => '❗', 'new' => '✨'];
                $icon = $icons[$data['type'] ?? 'info'] ?? 'ℹ️';
                $title = trim((string) ($data['title'] ?? ''));
                $message = trim((string) ($data['message'] ?? ''));
                return trim(($title !== '' ? "{$icon} **{$title}**" : $icon) . ($message !== '' ? "\n{$message}" : ''));

            case 'osrs_header':
                // Only reached inside sections.
                $text = '**' . strip_tags((string) ($data['header'] ?? '')) . '**';
                return !empty($data['subheader']) ? $text . "\n*" . strip_tags((string) $data['subheader']) . '*' : $text;

            case 'quote':
                $text = trim((string) ($data['text'] ?? ''));
                if ($text === '') {
                    return '';
                }
                $quote = '> ' . str_replace("\n", "\n> ", $text);
                return !empty($data['caption']) ? $quote . "\n> — *{$data['caption']}*" : $quote;

            case 'table':
                return $this->formatTable($data);

            case 'delimiter':
                return '✦ ✦ ✦';

            case 'raw':
                return trim(strip_tags((string) ($data['html'] ?? '')));

            default:
                return '';
        }
    }

    /**
     * Paragraph mini-markdown → Discord markdown. Headings, "- " lists (2 spaces per nesting
     * level), "> " quotes and inline styles are all native Discord markdown, so lines are kept;
     * only list bullets become "•" and blank lines are dropped (Discord keeps them otherwise).
     */
    public function formatParagraph(string $text): string
    {
        $out = [];
        foreach (explode("\n", str_replace("\r", '', $text)) as $line) {
            if (trim($line) === '') {
                continue;
            }
            $trimmed = ltrim($line);
            $indent = intdiv(strlen($line) - strlen($trimmed), 2);
            if (preg_match('/^[-*]\s+(.*)$/', $trimmed, $m)) {
                $out[] = str_repeat('  ', $indent) . '• ' . $m[1];
            } elseif (preg_match('/^(#{1,3})\s+(.+)$/', $trimmed, $m)) {
                $out[] = $m[1] . ' ' . $m[2];
            } else {
                $out[] = $trimmed;
            }
        }

        return implode("\n", $out);
    }

    /**
     * Tables. The editor stores rows in data.data (first row = headings); older content may use
     * data.content (+ withHeadings). Narrow tables become an aligned monospace grid, wider ones
     * a list with one line per row, because Discord has no table markdown and code blocks wrap.
     */
    public function formatTable(array $data): string
    {
        $rows = $data['data'] ?? $data['content'] ?? [];
        if (!is_array($rows)) {
            return '';
        }
        $rows = array_values(array_filter(array_map(function ($row) {
            return is_array($row) ? array_map(fn ($c) => trim(preg_replace('/\s+/', ' ', strip_tags((string) $c))), array_values($row)) : null;
        }, $rows), fn ($row) => $row !== null && implode('', $row) !== ''));

        if (!$rows) {
            return '';
        }

        $withHeadings = array_key_exists('withHeadings', $data) ? (bool) $data['withHeadings'] : true;
        $cols = max(array_map('count', $rows));
        $rows = array_map(fn ($row) => array_pad($row, $cols, ''), $rows);

        $widths = array_fill(0, $cols, 1);
        foreach ($rows as $row) {
            foreach ($row as $i => $cell) {
                $widths[$i] = max($widths[$i], min(mb_strwidth($cell), self::TABLE_CELL_MAX_WIDTH));
            }
        }
        $total = array_sum($widths) + 3 * ($cols - 1);

        if ($total <= self::TABLE_GRID_MAX_WIDTH) {
            $lines = [];
            foreach ($rows as $r => $row) {
                $cells = [];
                foreach ($row as $i => $cell) {
                    $cell = mb_strimwidth($cell, 0, self::TABLE_CELL_MAX_WIDTH, '…');
                    $cells[] = $cell . str_repeat(' ', $widths[$i] - mb_strwidth($cell));
                }
                $lines[] = rtrim(implode(' | ', $cells));
                if ($r === 0 && $withHeadings && count($rows) > 1) {
                    $lines[] = implode('-+-', array_map(fn ($w) => str_repeat('-', $w), $widths));
                }
            }
            return "```\n" . str_replace('```', "``\u{200B}`", implode("\n", $lines)) . "\n```";
        }

        // Too wide for a grid: one line per row, "Label — Heading: value · Heading: value".
        $headings = $withHeadings && count($rows) > 1 ? array_shift($rows) : null;
        $lines = [];
        foreach ($rows as $row) {
            $label = array_shift($row);
            $parts = [];
            foreach ($row as $i => $cell) {
                if ($cell === '') {
                    continue;
                }
                $name = $headings[$i + 1] ?? '';
                $parts[] = $name !== '' ? "{$name}: {$cell}" : $cell;
            }
            $lines[] = '• **' . ($label !== '' ? $label : '—') . '**' . ($parts ? ' — ' . implode(' · ', $parts) : '');
        }
        return implode("\n", $lines);
    }

    // ── Helpers ─────────────────────────────────────────────────────────

    /** Splits long text at line breaks, keeping ``` code blocks closed in every piece. */
    private function splitText(string $text, int $limit): array
    {
        if (mb_strlen($text) <= $limit) {
            return [$text];
        }

        $pieces = [];
        $current = '';
        $inCode = false;
        foreach (explode("\n", $text) as $line) {
            $candidate = $current === '' ? $line : $current . "\n" . $line;
            if (mb_strlen($candidate) + 4 > $limit && $current !== '') {
                $pieces[] = $inCode ? $current . "\n```" : $current;
                $current = $inCode ? "```\n" . $line : $line;
            } else {
                $current = $candidate;
            }
            while (mb_strlen($current) > $limit) {
                $pieces[] = mb_substr($current, 0, $limit);
                $current = mb_substr($current, $limit);
            }
            if (substr_count($line, '```') % 2 === 1) {
                $inCode = !$inCode;
            }
        }
        if ($current !== '') {
            $pieces[] = $current;
        }

        return $pieces;
    }

    private function absoluteUrl(string $url): string
    {
        if (preg_match('#^https?://#i', $url)) {
            return $url;
        }
        return $this->baseUrl . '/' . ltrim($url, '/');
    }

    private function truncate(string $text, int $limit): string
    {
        return mb_strlen($text) > $limit ? mb_substr($text, 0, $limit - 1) . '…' : $text;
    }
}
