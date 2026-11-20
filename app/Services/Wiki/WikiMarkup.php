<?php

namespace App\Services\Wiki;

use App\Models\WikiItem;
use App\Models\WikiNpc;
use App\Models\WikiPage;
use App\Models\WikiSlug;
use Illuminate\Support\Str;

/**
 * Renders wiki markup to HTML. Everything typed is escaped; only the constructs below make HTML.
 *
 * Lines:
 *   ## Heading / ### Smaller heading        - item / 1. item (indent 2 spaces to nest)
 *   > text  (a note; first line "> [!tip]" or "> [!warning]" picks the style)
 *   | a | b |  (table; a |---| row under the first makes it the header)          ---  (divider)
 *   ![caption](url)  (image: an uploaded /assets/wiki-uploads/... file, a committed /assets/wiki/images/... file or an
 *                     https URL; image lines with no blank line between them form one gallery row)
 *   {{drops npc=3224}}  (a data block, see WikiBlocks; alone on its line)
 * Inline:
 *   **bold**  *italic*  ***both***  `code`  [[Page title]]  [[Page title|text]]  [[npc:3224]]  [[item:16629|text]]
 *   [text](https://example.com)
 *   \* \[ \# ... : a backslash before any ASCII punctuation shows that character as plain text (so the visual editor
 *   can save text such as "**" or a line starting with "#" exactly). In tables, \| is a "|" inside a cell.
 * Lines of a paragraph keep their line breaks; a blank line starts a new paragraph.
 */
class WikiMarkup
{
    private array $pagesByKey = [];     // lower(title) / slug => WikiPage
    private array $subjectPages = [];   // "npc:3224" => WikiPage
    private array $names = [];          // "npc:3224" => name from the published data
    private array $headingIds = [];
    private array $missing = [];        // [[link]] targets with no page, collected while rendering
    private bool $inTable = false;      // item links in table cells get a small icon

    public function __construct(private WikiData $data, private WikiBlocks $blocks)
    {
    }

    /**
     * @return array{html: string, toc: array<int, array{level: int, id: string, text: string}>,
     *               placed: array<string, true>, missing: string[]}
     *         placed: data blocks used ("drops:npc:3224"); missing: link targets with no page (red links)
     */
    public function render(string $markup): array
    {
        $this->headingIds = [];
        $this->missing = [];
        $this->resolveLinks($markup);

        $lines = preg_split('/\r\n|\r|\n/', $markup);
        $html = '';
        $toc = [];
        $placed = [];
        $para = [];

        $flush = function () use (&$para, &$html) {
            if ($para) {
                $html .= '<p>' . implode('<br>', array_map(fn ($l) => $this->inline($l), $para)) . '</p>';
                $para = [];
            }
        };

        $count = count($lines);
        for ($i = 0; $i < $count; $i++) {
            $line = rtrim($lines[$i]);
            $trim = ltrim($line);

            if ($trim === '') {
                $flush();
                continue;
            }

            // {{block args}}
            if (preg_match('/^\{\{\s*([a-z]+)((?:\s+[a-z]+\s*=\s*[^\s}]+)*)\s*\}\}$/i', $trim, $m)) {
                $flush();
                preg_match_all('/([a-z]+)\s*=\s*([^\s}]+)/i', $m[2], $pairs, PREG_SET_ORDER);
                $args = [];
                foreach ($pairs as $p) {
                    $args[strtolower($p[1])] = $p[2];
                }
                $block = $this->blocks->render($m[1], $args);
                if ($block['key']) {
                    $placed[$block['key']] = true;
                }
                $html .= '<div class="wk-embed wk-embed-' . e(strtolower($m[1])) . '">' . $block['html'] . '</div>';
                continue;
            }

            if (preg_match('/^(#{1,4})\s+(.+)$/', $trim, $m)) {
                $flush();
                $level = max(2, min(4, strlen($m[1]) + (strlen($m[1]) === 1 ? 1 : 0)));
                $text = trim($m[2], " \t#");
                $id = $this->headingId($text);
                $toc[] = ['level' => $level, 'id' => $id, 'text' => $text];
                $html .= "<h{$level} id=\"{$id}\">" . $this->inline($text) . "</h{$level}>";
                continue;
            }

            if (preg_match('/^(-{3,}|\*{3,})$/', $trim)) {
                $flush();
                $html .= '<hr>';
                continue;
            }

            if (preg_match('/^!\[([^\]]*)\]\(([^)\s]+)\)$/', $trim, $m)) {
                $flush();
                $figures = [];
                while ($i < $count && preg_match('/^!\[([^\]]*)\]\(([^)\s]+)\)$/', trim($lines[$i]), $im)) {
                    $figures[] = $this->image($im[2], $im[1]);
                    $i++;
                }
                $i--;
                $html .= count($figures) > 1 ? '<div class="wk-gallery">' . implode('', $figures) . '</div>' : $figures[0];
                continue;
            }

            if (preg_match('/^([-*]|\d+\.)\s+/', $trim)) {
                $flush();
                $block = [];
                while ($i < $count && preg_match('/^(\s*)([-*]|\d+\.)\s+(.*)$/', rtrim($lines[$i]), $lm)) {
                    $block[] = [intdiv(strlen(str_replace("\t", '  ', $lm[1])), 2), ctype_digit(rtrim($lm[2], '.')) ? 'ol' : 'ul', $lm[3]];
                    $i++;
                }
                $i--;
                $html .= $this->lists($block);
                continue;
            }

            if (str_starts_with($trim, '>')) {
                $flush();
                $quote = [];
                while ($i < $count && str_starts_with(ltrim($lines[$i]), '>')) {
                    $quote[] = ltrim(substr(ltrim(rtrim($lines[$i])), 1));
                    $i++;
                }
                $i--;
                $style = 'note';
                if ($quote && preg_match('/^\[!(note|tip|warning)\]\s*(.*)$/i', $quote[0], $qm)) {
                    $style = strtolower($qm[1]);
                    $quote[0] = $qm[2];
                    if ($quote[0] === '') {
                        array_shift($quote);
                    }
                }
                $html .= '<div class="wk-callout wk-callout-' . $style . '">' . implode('<br>', array_map(fn ($l) => $this->inline($l), $quote)) . '</div>';
                continue;
            }

            if (str_starts_with($trim, '|')) {
                $flush();
                $rows = [];
                while ($i < $count && str_starts_with(ltrim($lines[$i]), '|')) {
                    $rows[] = trim($lines[$i]);
                    $i++;
                }
                $i--;
                $html .= $this->table($rows);
                continue;
            }

            $para[] = $trim;
        }
        $flush();

        return [
            'html' => $html,
            'toc' => $toc,
            'placed' => $placed,
            'missing' => array_values(array_unique($this->missing)),
        ];
    }

    /** Inline formatting of one line of text. Links and code are cut out first, the rest is escaped. */
    private function inline(string $text): string
    {
        $parts = [];
        $token = function (string $html) use (&$parts) {
            $parts[] = $html;

            return "\x01" . (count($parts) - 1) . "\x02";
        };

        $text = preg_replace_callback('/`([^`]+)`/', fn ($m) => $token('<code>' . e($m[1]) . '</code>'), $text);
        $text = preg_replace_callback('/\\\\([!-\/:-@\[-`{-~])/', fn ($m) => $token(e($m[1])), $text);
        $text = preg_replace_callback('/\[\[([^\]|]+)(?:\|([^\]]+))?\]\]/', fn ($m) => $token($this->wikiLink(trim($m[1]), isset($m[2]) ? trim($m[2]) : null)), $text);
        $text = preg_replace_callback('/\[([^\]]+)\]\((https?:\/\/[^)\s]+)\)/i', fn ($m) => $token(
            '<a href="' . e($m[2]) . '" class="wk-extlink" target="_blank" rel="nofollow noopener noreferrer">' . e($m[1]) . ' <i class="fas fa-arrow-up-right-from-square" aria-hidden="true"></i></a>'
        ), $text);

        $text = e($text);
        $text = preg_replace('/\*\*\*(.+?)\*\*\*(?!\*)/', '<strong><em>$1</em></strong>', $text);
        $text = preg_replace('/\*\*(.+?)\*\*(?!\*)/', '<strong>$1</strong>', $text);
        $text = preg_replace('/(?<![*\w])\*(?!\s)(.+?)(?<!\s)\*(?![*\w])/', '<em>$1</em>', $text);

        // Tokens can hold tokens (an escaped character inside a link text), so restore until none are left.
        for ($guard = 0; $guard < 4 && str_contains($text, "\x01"); $guard++) {
            $text = preg_replace_callback("/\x01(\d+)\x02/", fn ($m) => $parts[(int) $m[1]], $text);
        }

        return $text;
    }

    private function wikiLink(string $target, ?string $label): string
    {
        if (preg_match('/^(npc|item)\s*:\s*(\d+)$/i', $target, $m)) {
            $key = strtolower($m[1]) . ':' . (int) $m[2];
            $page = $this->subjectPages[$key] ?? null;
            $name = $this->names[$key] ?? null;
            $text = $label ?? $name ?? ucfirst($key);
            // A draft page (e.g. a stub) is linked through /wiki/npc|item/{id}, which shows the game data to readers
            // and redirects editors to the draft; linking the draft itself would be a 404 for readers after launch.
            $icon = $this->inTable && $name && strtolower($m[1]) === 'item' ? $this->itemIcon((int) $m[2], $name) : '';
            if ($page && ($page->isPublished() || !$name)) {
                return '<a href="' . e($page->url()) . '" class="wk-link' . ($page->isPublished() ? '' : ' is-draft') . ($icon ? ' wk-iconlink' : '') . '">' . $icon . e($text) . '</a>';
            }
            if ($name) {
                $route = strtolower($m[1]) === 'npc' ? 'wiki.npc' : 'wiki.item';

                return '<a href="' . e(route($route, (int) $m[2])) . '" class="wk-link' . ($icon ? ' wk-iconlink' : '') . '">' . $icon . e($text) . '</a>';
            }

            return '<span class="wk-link-gone" title="Not in the published game data">' . e($text) . '</span>';
        }

        $page = $this->pagesByKey[mb_strtolower($target)] ?? $this->pagesByKey[Str::slug($target)] ?? null;
        $text = $label ?? $target;
        if ($page) {
            return '<a href="' . e($page->url()) . '" class="wk-link' . ($page->isPublished() ? '' : ' is-draft') . '">' . e($text) . '</a>';
        }

        $this->missing[] = $target;

        return '<a href="' . e(route('wiki.manage.pages.create', ['title' => $target])) . '" class="wk-link-missing" title="No page yet: create it" rel="nofollow">' . e($text) . '</a>';
    }

    /** The item's 32px sprite (else its small render) shown before an item link in a table cell. */
    private function itemIcon(int $itemId, string $name): string
    {
        $sprite = WikiFormat::icon($itemId);
        $url = $sprite ?? WikiFormat::smallRender($itemId);

        return $url ? '<img src="' . e($url) . '" alt="" class="wk-linkicon' . ($sprite ? ' is-sprite' : '') . '" width="24" height="24" loading="lazy" decoding="async">' : '';
    }

    /** Looks up every [[link]] target of the text in one go. */
    private function resolveLinks(string $markup): void
    {
        $this->pagesByKey = $this->subjectPages = $this->names = [];
        preg_match_all('/\[\[([^\]|]+)(?:\|(?:\\\\.|[^\]\\\\])+)?\]\]/', $markup, $m);
        $titles = [];
        $ids = ['npc' => [], 'item' => []];
        foreach (array_unique(array_map('trim', $m[1])) as $target) {
            if (preg_match('/^(npc|item)\s*:\s*(\d+)$/i', $target, $sm)) {
                $ids[strtolower($sm[1])][] = (int) $sm[2];
            } else {
                $titles[] = $target;
            }
        }

        if ($titles) {
            $slugs = array_map(fn ($t) => Str::slug($t), $titles);
            $pages = WikiPage::whereIn('title', $titles)->orWhereIn('slug', $slugs)->get();
            foreach ($pages as $page) {
                $this->pagesByKey[mb_strtolower($page->title)] = $page;
                $this->pagesByKey[$page->slug] = $page;
            }
            $old = WikiSlug::whereIn('slug', $slugs)->get();
            if ($old->isNotEmpty()) {
                $byId = WikiPage::whereIn('id', $old->pluck('page_id'))->get()->keyBy('id');
                foreach ($old as $o) {
                    if (isset($byId[$o->page_id])) {
                        $this->pagesByKey[$o->slug] ??= $byId[$o->page_id];
                    }
                }
            }
        }

        foreach ($ids as $type => $list) {
            if (!$list) {
                continue;
            }
            foreach (WikiPage::where('type', $type)->whereIn('subject_id', $list)->get() as $page) {
                $this->subjectPages["$type:{$page->subject_id}"] = $page;
            }
            if ($importId = $this->data->importId()) {
                $rows = $type === 'npc'
                    ? WikiNpc::where('import_id', $importId)->whereIn('npc_id', $list)->pluck('name', 'npc_id')
                    : WikiItem::where('import_id', $importId)->whereIn('item_id', $list)->pluck('name', 'item_id');
                foreach ($rows as $id => $name) {
                    $this->names["$type:$id"] = $name;
                }
            }
        }
    }

    private function lists(array $items): string
    {
        $html = '';
        $stack = []; // [level, tag]
        foreach ($items as [$level, $tag, $text]) {
            $level = min($level, count($stack)); // never skip a level
            while (count($stack) > $level + 1) {
                $html .= '</li></' . array_pop($stack)[1] . '>';
            }
            if (count($stack) === $level + 1 && end($stack)[1] !== $tag) {
                $html .= '</li></' . array_pop($stack)[1] . '>';
            }
            if (count($stack) === $level + 1) {
                $html .= '</li>';
            } else {
                $stack[] = [$level, $tag];
                $html .= "<{$tag}>";
            }
            $html .= '<li>' . $this->inline($text);
        }
        while ($stack) {
            $html .= '</li></' . array_pop($stack)[1] . '>';
        }

        return $html;
    }

    private function table(array $rows): string
    {
        // Split on "|" but not on an escaped "\|" (a pipe inside a cell).
        $cells = fn (string $row) => array_map('trim', self::splitCells(trim(trim($row), '|')));
        $head = null;
        if (count($rows) >= 2 && preg_match('/^\|?\s*:?-{2,}:?\s*(\|\s*:?-{2,}:?\s*)*\|?$/', $rows[1])) {
            $head = $cells($rows[0]);
            $rows = array_slice($rows, 2);
        }

        $this->inTable = true;
        $html = '<div class="wk-tablewrap"><table class="wk-table wk-table-text">';
        if ($head) {
            $html .= '<thead><tr>' . implode('', array_map(fn ($c) => '<th>' . $this->inline($c) . '</th>', $head)) . '</tr></thead>';
        }
        $html .= '<tbody>';
        foreach ($rows as $row) {
            $html .= '<tr>' . implode('', array_map(fn ($c) => '<td>' . $this->inline($c) . '</td>', $cells($row))) . '</tr>';
        }
        $this->inTable = false;

        return $html . '</tbody></table></div>';
    }

    /**
     * Table cells: split on "|", except an escaped "\|" and the "|" of a [[target|text]] link. (Same as splitCells in
     * resources/js/wiki-editor/markup.js.) A row with an unclosed "[[" splits on every unescaped "|".
     */
    public static function splitCells(string $row): array
    {
        $cells = [];
        $cur = '';
        $inLink = false;
        $len = strlen($row);
        for ($i = 0; $i < $len; $i++) {
            $c = $row[$i];
            if ($c === '\\' && $i + 1 < $len) {
                $cur .= $c . $row[++$i];
            } elseif (!$inLink && substr($row, $i, 2) === '[[') {
                $inLink = true;
                $cur .= '[[';
                $i++;
            } elseif ($inLink && substr($row, $i, 2) === ']]') {
                $inLink = false;
                $cur .= ']]';
                $i++;
            } elseif ($c === '|' && !$inLink) {
                $cells[] = $cur;
                $cur = '';
            } else {
                $cur .= $c;
            }
        }
        if ($inLink) {
            return preg_split('/(?<!\\\\)\|/', $row);
        }
        $cells[] = $cur;

        return $cells;
    }

    private function image(string $url, string $caption): string
    {
        $ok = ((str_starts_with($url, '/assets/wiki-uploads/') || str_starts_with($url, '/assets/wiki/images/')) && !str_contains($url, '..'))
            || preg_match('#^https://[^\s"<>]+$#i', $url);
        if (!$ok) {
            return '<div class="wk-problem"><i class="fas fa-triangle-exclamation" aria-hidden="true"></i> Images must be uploaded or use an https:// address.</div>';
        }
        $src = str_starts_with($url, '/') ? asset(ltrim($url, '/')) : $url;
        $html = '<figure class="wk-figure"><img src="' . e($src) . '" alt="' . e($caption) . '" loading="lazy">';
        if ($caption !== '') {
            $html .= '<figcaption>' . e($caption) . '</figcaption>';
        }

        return $html . '</figure>';
    }

    private function headingId(string $text): string
    {
        $base = Str::slug(strip_tags($text)) ?: 'section';
        $id = $base;
        for ($n = 2; isset($this->headingIds[$id]); $n++) {
            $id = "{$base}-{$n}";
        }
        $this->headingIds[$id] = true;

        return $id;
    }
}
