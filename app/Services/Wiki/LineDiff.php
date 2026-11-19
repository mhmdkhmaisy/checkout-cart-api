<?php

namespace App\Services\Wiki;

/** Line-by-line diff of two texts (longest common subsequence), for wiki revision history. */
final class LineDiff
{
    // Above this many line pairs the diff is skipped (keeps a request fast on huge pages).
    private const MAX_CELLS = 4_000_000;

    /**
     * @return array<int, array{0: string, 1: string}>|null [op, line] with op ' ' (same), '-' (removed), '+' (added);
     *         null when the texts are too large to compare
     */
    public static function lines(string $old, string $new): ?array
    {
        $a = $old === '' ? [] : preg_split('/\r\n|\r|\n/', $old);
        $b = $new === '' ? [] : preg_split('/\r\n|\r|\n/', $new);

        // Trim the common start and end first; most edits touch a few lines.
        $start = 0;
        while ($start < count($a) && $start < count($b) && $a[$start] === $b[$start]) {
            $start++;
        }
        $endA = count($a);
        $endB = count($b);
        while ($endA > $start && $endB > $start && $a[$endA - 1] === $b[$endB - 1]) {
            $endA--;
            $endB--;
        }

        $midA = array_slice($a, $start, $endA - $start);
        $midB = array_slice($b, $start, $endB - $start);
        $n = count($midA);
        $m = count($midB);
        if ($n * $m > self::MAX_CELLS) {
            return null;
        }

        // LCS lengths from the end
        $lcs = array_fill(0, $n + 1, array_fill(0, $m + 1, 0));
        for ($i = $n - 1; $i >= 0; $i--) {
            for ($j = $m - 1; $j >= 0; $j--) {
                $lcs[$i][$j] = $midA[$i] === $midB[$j] ? $lcs[$i + 1][$j + 1] + 1 : max($lcs[$i + 1][$j], $lcs[$i][$j + 1]);
            }
        }

        $out = [];
        for ($k = 0; $k < $start; $k++) {
            $out[] = [' ', $a[$k]];
        }
        $i = $j = 0;
        while ($i < $n && $j < $m) {
            if ($midA[$i] === $midB[$j]) {
                $out[] = [' ', $midA[$i]];
                $i++;
                $j++;
            } elseif ($lcs[$i + 1][$j] >= $lcs[$i][$j + 1]) {
                $out[] = ['-', $midA[$i++]];
            } else {
                $out[] = ['+', $midB[$j++]];
            }
        }
        while ($i < $n) {
            $out[] = ['-', $midA[$i++]];
        }
        while ($j < $m) {
            $out[] = ['+', $midB[$j++]];
        }
        for ($k = $endA; $k < count($a); $k++) {
            $out[] = [' ', $a[$k]];
        }

        return $out;
    }

    /** Keeps changed lines plus $context unchanged lines around them; gaps become ['…', ''] rows. */
    public static function compact(array $diff, int $context = 3): array
    {
        $keep = [];
        foreach ($diff as $i => [$op]) {
            if ($op !== ' ') {
                for ($k = max(0, $i - $context); $k <= min(count($diff) - 1, $i + $context); $k++) {
                    $keep[$k] = true;
                }
            }
        }
        $out = [];
        $last = -1;
        foreach (array_keys($keep) as $k) {
            if ($last >= 0 && $k > $last + 1) {
                $out[] = ['…', ''];
            }
            $out[] = $diff[$k];
            $last = $k;
        }

        return $out;
    }
}
