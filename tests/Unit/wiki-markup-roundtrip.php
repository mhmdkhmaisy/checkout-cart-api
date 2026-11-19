<?php

/*
 * Checks that the visual editor saves pages faithfully: the PHP renderer must draw each case's original markup and
 * the markup the editor saves (resources/js/wiki-editor/markup.js) the same way.
 *
 *   node tests/Unit/wiki-markup-roundtrip.test.mjs --dump storage/framework/testing-wiki-roundtrip.json
 *   php tests/Unit/wiki-markup-roundtrip.php storage/framework/testing-wiki-roundtrip.json
 *
 * Needs the app (database for link lookups). Known, accepted differences are listed in ALLOWED.
 */

require __DIR__ . '/../../vendor/autoload.php';
$app = require __DIR__ . '/../../bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

// The editor evens out ragged tables (every row gets the same number of cells) and drops private-use characters.
const ALLOWED = ['tables_ragged', 'private_use_chars'];

$file = $argv[1] ?? null;
if (!$file || !is_file($file)) {
    fwrite(STDERR, "Usage: php tests/Unit/wiki-markup-roundtrip.php <dump.json>\n");
    exit(2);
}

$markup = app(App\Services\Wiki\WikiMarkup::class);
$failed = 0;
$cases = json_decode(file_get_contents($file), true);
foreach ($cases as $case) {
    $a = $markup->render($case['source'])['html'];
    $b = $markup->render($case['saved'])['html'];
    if ($a !== $b) {
        if (in_array($case['name'], ALLOWED, true)) {
            echo "allowed difference: {$case['name']}\n";
            continue;
        }
        $failed++;
        echo "FAIL {$case['name']}\n  source: " . json_encode($case['source']) . "\n  saved:  " . json_encode($case['saved']) . "\n  html a: $a\n  html b: $b\n";
    }
}

echo $failed ? "$failed failed\n" : 'OK (' . count($cases) . " cases render the same after saving)\n";
exit($failed ? 1 : 0);
