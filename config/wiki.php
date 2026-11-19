<?php

return [

    /*
    | While false, /wiki is only open to owners (and, from phase 2, wiki editors); everyone else gets 404.
    | Set to true at the Reforged launch (then run php artisan config:cache).
    */
    'public' => env('WIKI_PUBLIC', false),

    /*
    | Bearer token for POST /api/wiki/import (the game's wiki data export). Empty disables the endpoint.
    | Use a long random value, e.g. php -r "echo bin2hex(random_bytes(32));". Never commit it.
    */
    'import_token' => env('WIKI_IMPORT_TOKEN', ''),

    // Largest bundle accepted, after gzip decompression.
    'max_bundle_bytes' => 20 * 1024 * 1024,

    // Bundle schema versions this site understands (see docs/wiki-plan.md and the remaster repo's
    // docs/wiki/api/wiki-data-export.md).
    'schema_versions' => [1],
];
