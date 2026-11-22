<?php

namespace App\Services\Updates;

/**
 * Renders Discord markdown as HTML for the admin preview (an approximation of Discord's look).
 * Everything is escaped first; only the markdown below becomes tags.
 */
class DiscordMarkdown
{
    public static function toHtml(string $text): string
    {
        $blocks = [];
        // Code blocks first, so nothing inside them is formatted.
        $text = preg_replace_callback('/```(?:[a-z0-9+-]*\n)?(.*?)```/s', function ($m) use (&$blocks) {
            $blocks[] = '<pre class="dc-codeblock">' . e(rtrim($m[1], "\n")) . '</pre>';
            return "\x00B" . (count($blocks) - 1) . "\x00";
        }, $text);

        $html = [];
        $quote = [];
        $flushQuote = function () use (&$quote, &$html) {
            if ($quote) {
                $html[] = '<blockquote class="dc-quote">' . implode('<br>', $quote) . '</blockquote>';
                $quote = [];
            }
        };

        $lines = explode("\n", $text);
        foreach ($lines as $i => $line) {
            if (preg_match('/^>>> ?(.*)$/', $line, $m)) {
                $flushQuote();
                $rest = array_merge([$m[1]], array_slice($lines, $i + 1));
                $html[] = '<blockquote class="dc-quote">' . implode('<br>', array_map([self::class, 'line'], $rest)) . '</blockquote>';
                break;
            }
            if (preg_match('/^> ?(.*)$/', $line, $m)) {
                $quote[] = self::line($m[1]);
                continue;
            }
            $flushQuote();
            $html[] = self::line($line);
        }
        $flushQuote();

        $out = implode('<br>', $html);
        // Block-level elements already break the line.
        $out = preg_replace('#<br>(<(?:h[1-3]|blockquote|pre)\b)#', '$1', $out);
        $out = preg_replace('#(</(?:h[1-3]|blockquote|pre)>)<br>#', '$1', $out);

        return preg_replace_callback("/\x00B(\d+)\x00/", fn ($m) => $blocks[(int) $m[1]], $out);
    }

    private static function line(string $line): string
    {
        if (str_starts_with($line, "\x00B")) {
            return $line;
        }
        if (preg_match('/^(#{1,3}) (.+)$/', $line, $m)) {
            $level = strlen($m[1]);
            return "<h{$level} class=\"dc-h{$level}\">" . self::inline($m[2]) . "</h{$level}>";
        }
        if (preg_match('/^-# (.+)$/', $line, $m)) {
            return '<span class="dc-subtext">' . self::inline($m[1]) . '</span>';
        }
        if (preg_match('/^(\s*)[-*] (.+)$/', $line, $m)) {
            return str_repeat('&nbsp;&nbsp;', intdiv(strlen($m[1]), 2)) . '• ' . self::inline($m[2]);
        }
        if (preg_match('/^(\s+)(.*)$/', $line, $m)) {
            return str_repeat('&nbsp;', strlen($m[1])) . self::inline($m[2]);
        }
        return self::inline($line);
    }

    private static function inline(string $text): string
    {
        $codes = [];
        $text = preg_replace_callback('/`([^`]+)`/', function ($m) use (&$codes) {
            $codes[] = '<code class="dc-code">' . e($m[1]) . '</code>';
            return "\x00C" . (count($codes) - 1) . "\x00";
        }, $text);

        $text = e($text);
        $text = preg_replace('/\[([^\]]+)\]\((https?:\/\/[^\s)]+)\)/', '<a href="$2" target="_blank" rel="noopener">$1</a>', $text);
        $text = preg_replace('/(?<!["=>])\b(https?:\/\/[^\s<]+)/', '<a href="$1" target="_blank" rel="noopener">$1</a>', $text);
        $text = preg_replace('/\*\*(.+?)\*\*/s', '<strong>$1</strong>', $text);
        $text = preg_replace('/__(.+?)__/s', '<u>$1</u>', $text);
        $text = preg_replace('/(?<![\*\w])\*(?!\s)(.+?)(?<!\s)\*(?![\*\w])/s', '<em>$1</em>', $text);
        $text = preg_replace('/~~(.+?)~~/s', '<s>$1</s>', $text);
        $text = preg_replace('/\|\|(.+?)\|\|/s', '<span class="dc-spoiler">$1</span>', $text);

        return preg_replace_callback("/\x00C(\d+)\x00/", fn ($m) => $codes[(int) $m[1]], $text);
    }
}
