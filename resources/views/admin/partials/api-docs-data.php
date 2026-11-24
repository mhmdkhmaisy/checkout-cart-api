<?php

/*
 * Content of the admin API docs page (resources/views/admin/api-docs.blade.php).
 * Written from the controllers on 2026-11-19; keep it in step with routes/api.php, routes/web.php and routes/vote.php.
 *
 * Each endpoint: method, path, auth, summary, params [[name, required, rule/type, description]],
 * responses [[label, body]], notes [string].
 */

$public = 'Public';
$claimAuth = 'ARAGON-AUTH header';

return [
    [
        'id' => 'store',
        'icon' => 'fa-cart-shopping',
        'title' => 'Store & Checkout',
        'intro' => 'Used by the store page. Prices and product names always come from the products table; buyers pay on PayPal or Coinbase and are sent back to the web pages /payment/success or /payment/cancel.',
        'endpoints' => [
            [
                'method' => 'GET', 'path' => '/api/products', 'auth' => $public,
                'summary' => 'Active products ordered by name. No parameters, no pagination. The route is marked "for testing"; the store page itself does not use it.',
                'responses' => [
                    ['200 OK', <<<'JSON'
{
  "products": [
    {"id": 3, "product_name": "Donator Rank", "item_id": 13190, "qty_unit": 1, "price": "9.99", "is_active": true}
  ]
}
JSON],
                ],
                'notes' => ['price is a decimal string. Bundle contents and categories are not included.'],
            ],
            [
                'method' => 'POST', 'path' => '/api/checkout', 'auth' => $public,
                'summary' => 'Creates a pending order with its items and a PayPal order or Coinbase charge, and returns the payment URL to send the buyer to.',
                'params' => [
                    ['user_id', true, 'string', 'In-game username; stored as orders.username.'],
                    ['payment_method', true, 'paypal | coinbase', ''],
                    ['items', true, 'array, min 1', ''],
                    ['items.*.product_id', true, 'integer', 'Must be an active product, otherwise 422.'],
                    ['items.*.name', false, 'string', 'Ignored; the product name is used.'],
                    ['items.*.price', false, 'numeric', 'Ignored; the product price is used (a different value is logged as a price mismatch).'],
                    ['items.*.quantity', true, 'integer, min 1', 'total_qty = quantity x product qty_unit.'],
                    ['currency', false, 'USD | EUR | GBP', 'Default USD.'],
                ],
                'request' => <<<'JSON'
{
  "user_id": "DragonWarrior",
  "payment_method": "paypal",
  "currency": "USD",
  "items": [
    {"product_id": 3, "name": "Donator Rank", "price": 9.99, "quantity": 1}
  ]
}
JSON,
                'responses' => [
                    ['200 OK', <<<'JSON'
{
  "success": true,
  "order_id": 812,
  "payment_url": "https://www.paypal.com/checkoutnow?token=5O190127TN364715T",
  "payment_id": "5O190127TN364715T",
  "message": "Checkout initiated successfully"
}
JSON],
                    ['400 Provider error', <<<'JSON'
{"success": false, "error": "PayPal order creation failed"}
JSON],
                    ['422 Unavailable product', <<<'JSON'
{
  "success": false,
  "error": "One or more items in your basket are no longer available. Please refresh the store.",
  "details": {"unavailable_product_ids": [42]}
}
JSON],
                    ['422 Validation', <<<'JSON'
{
  "success": false,
  "error": "Validation failed",
  "details": {"items.0.price": ["The items.0.price field is required."]}
}
JSON],
                    ['500', <<<'JSON'
{"success": false, "error": "Checkout processing failed"}
JSON],
                ],
                'notes' => [
                    'The order total is the sum of product price x quantity, taken from the database. A zero total is rejected with 422 "Order total must be greater than zero".',
                    '400 errors: "PayPal order creation failed", "PayPal approval URL not found", "PayPal integration error", "Coinbase charge creation failed", "Coinbase integration error". The order is set to failed.',
                    'PayPal: return_url / cancel_url are /payment/success?order_id= and /payment/cancel?order_id=. Coinbase: hosted_url, with order_id and user_id in the charge metadata.',
                    'The order becomes paid only through the webhooks (or the legacy PayPal return URL below).',
                ],
            ],
            [
                'method' => 'GET', 'path' => '/payment/success · /payment/cancel', 'auth' => 'Public (web pages)',
                'summary' => 'Where PayPal and Coinbase send the buyer back. success shows the order (looked up by payment_id / token, then order_id) and changes nothing; cancel marks a still-pending order as failed.',
                'params' => [
                    ['order_id', false, 'query', 'Set by checkout.'],
                    ['token', false, 'query', 'Added by PayPal.'],
                ],
                'responses' => [['200', 'HTML page (payment/success or payment/cancel view).']],
            ],
            [
                'method' => 'GET', 'path' => '/api/checkout/{paypal|coinbase}/{success|cancel}', 'auth' => $public,
                'summary' => 'Legacy return URLs; checkout no longer sends buyers here. All four answer JSON 200 and echo the query string in data.',
                'responses' => [
                    ['paypal/success', <<<'JSON'
{"success": true, "message": "PayPal payment completed successfully", "data": {"token": "5O190127TN364715T"}}
JSON],
                    ['*/cancel', <<<'JSON'
{"success": false, "message": "PayPal payment was cancelled", "data": {}}
JSON],
                ],
                'notes' => [
                    'paypal/success with ?token= captures that PayPal order and marks the order paid, without promotion tracking or order events. It answers success even when the capture fails.',
                    'coinbase/success and both cancel routes have no side effects.',
                ],
            ],
        ],
    ],

    [
        'id' => 'claim',
        'icon' => 'fa-gift',
        'title' => 'Game Server Claims',
        'intro' => 'Called by the game server for ::claimdonation, vote rewards and Account Storage. For the two claim endpoints, calling is the claim: the rows are marked claimed before the response is sent, so a lost response means lost items. The Account Storage sync only marks rows delivered when the server reports them.',
        'auth_box' => true,
        'endpoints' => [
            [
                'method' => 'GET', 'path' => '/api/claim/{username}', 'auth' => $claimAuth,
                'summary' => 'Returns the items of every paid order of this player that still has unclaimed items, and marks those items claimed.',
                'params' => [
                    ['username', true, 'path', 'URL-decoded; matched exactly against orders.username.'],
                    ['server_id', false, 'string, max 100', 'Filters orders by server_id. Checkout never sets it, so passing one matches nothing.'],
                ],
                'request' => "GET /api/claim/DragonWarrior\nARAGON-AUTH: <RSPS_SERVER_KEY>\nX-Client-IP: <player ip, optional>",
                'responses' => [
                    ['200 Claimed', <<<'JSON'
{
  "success": true,
  "items": [
    {"item_id": 13190, "qty": 1},
    {"item_id": 995, "qty": 10000000}
  ],
  "total_gross": 19.98,
  "message": "Items claimed successfully"
}
JSON],
                    ['200 Nothing', <<<'JSON'
{"success": true, "items": [], "total_gross": 0, "message": "No items to claim"}
JSON],
                    ['500', <<<'JSON'
{"success": false, "error": "Failed to claim items"}
JSON],
                ],
                'notes' => [
                    'Bundles are expanded: one entry per bundle item with qty = bundle qty_unit x quantity bought. Other products give qty = total_qty. Duplicate item_ids are not merged.',
                    'Sets claimed, claimed_at and claim_ip (X-Client-IP header, else the caller IP) and writes one PLAYER.ORDER.CLAIMED order event.',
                    'total_gross is the sum of the matched orders\' amounts.',
                    'Items whose product was deleted are skipped and stay unclaimed.',
                ],
            ],
            [
                'method' => 'GET', 'path' => '/api/claimVote/{playerName}', 'auth' => $claimAuth,
                'summary' => 'Returns this player\'s completed, unclaimed votes (callback received) and marks them claimed.',
                'params' => [['playerName', true, 'path', 'URL-decoded; matched exactly against votes.username.']],
                'responses' => [
                    ['200 Claimed', <<<'JSON'
{
  "success": true,
  "votes": [
    {"id": 5521, "site_name": "RuneLocus", "site_id": 2, "voted_at": "2026-11-19T10:15:00+00:00"}
  ],
  "count": 1,
  "message": "1 vote(s) claimed successfully"
}
JSON],
                    ['200 Nothing', <<<'JSON'
{"success": true, "votes": [], "message": "No unclaimed votes found"}
JSON],
                    ['500', <<<'JSON'
{"success": false, "error": "Failed to claim votes"}
JSON],
                ],
                'notes' => ['There is no count key when nothing was claimed.'],
            ],
            [
                'method' => 'POST', 'path' => '/api/storage/sync', 'auth' => $claimAuth,
                'summary' => 'Account Storage (docs/account-storage-plan.md), called by the game server every 30 s. Reports the rows it gave (delivered) and could not give (deferred) since the last call, and fetches the pending rows of the players online now. Reports are applied first, in the same transaction. Rows handed out stay pending until reported delivered, so a lost response loses nothing.',
                'params' => [
                    ['server_id', false, 'string, max 50', 'World name; stored as delivered_world.'],
                    ['online', true, 'array of strings, max 2,000', 'Online game names. Matched case-insensitively, + and _ count as spaces. May be empty.'],
                    ['delivered', false, 'array, max 2,000', '{id, username}: rows the server gave and saved. Marked delivered (also when cancelled meanwhile).'],
                    ['deferred', false, 'array, max 2,000', '{id, username, reason}: rows it could not give (reason "full", "invalid_item"). Stay pending; the reason shows in /admin/account-storage.'],
                ],
                'request' => <<<'JSON'
{
  "server_id": "world1",
  "online": ["Aragon", "Big Mike"],
  "delivered": [{"id": 101, "username": "Aragon"}],
  "deferred": [{"id": 103, "username": "Big Mike", "reason": "full"}]
}
JSON,
                'responses' => [
                    ['200 OK', <<<'JSON'
{
  "success": true,
  "acked": [101, 103],
  "items": [
    {"id": 104, "username": "Aragon", "item_id": 14484, "amount": 1, "note": "Event prize"}
  ],
  "more": false,
  "next_sync": 30
}
JSON],
                    ['422', <<<'JSON'
{"success": false, "message": "Invalid request: The online field must be present."}
JSON],
                    ['500', <<<'JSON'
{"success": false, "message": "Sync failed"}
JSON],
                ],
                'notes' => [
                    'acked lists every reported id the site has finished with (delivered, deferred, unknown or already delivered); the server stops resending those. A report whose username does not match the row is not applied and is logged.',
                    'At most 500 items per answer, oldest first; more: true means call again right away. Each row handed out gets sent_count + 1 and last_sent_at.',
                    'next_sync is the suggested wait in seconds before the next call (the server clamps it to 10..300).',
                    'Every successful call also records its time, next_sync and the online names in account_storage_sync_status (one row per server_id), for the countdown, the "not syncing" warning and the online tags in /admin/account-storage.',
                    'Bodies over 256 KB get 413. The game server must keep the ids it gave in the player save, so a row sent twice (lost report) is not given twice.',
                    'Requests with the right ARAGON-AUTH key share a 600/min limit instead of the 60/min per IP of the api group (all game-server calls come from one IP). Queries of this route are not written to performance_logs.',
                ],
            ],
        ],
    ],

    [
        'id' => 'patches',
        'icon' => 'fa-code-branch',
        'title' => 'Launcher Patches',
        'intro' => 'Used by the game launcher (CacheUpdateManager): it reads /latest, then downloads the combined zip on a fresh install or each newer delta by id. Response shapes and status codes must stay backward compatible.',
        'endpoints' => [
            [
                'method' => 'GET', 'path' => '/api/cache/patches/latest', 'auth' => $public,
                'summary' => 'The latest version (newest by created_at, not highest number) and every patch, newest first. Always 200; 0.0.0 when there are no patches.',
                'responses' => [
                    ['200 OK', <<<'JSON'
{
  "latest_version": "1.0.59",
  "patches": [
    {"id": 61, "version": "1.0.59", "is_base": false, "size": 482133, "file_count": 3, "created_at": "2026-11-18T03:00:12.000000Z"},
    {"id": 45, "version": "1.0.43", "is_base": true, "size": 91827364, "file_count": 40, "created_at": "2026-10-01T03:00:09.000000Z"}
  ]
}
JSON],
                ],
                'notes' => ['Cache-Control: public, max-age=300. Server cache key patch_latest_version (300 s).'],
            ],
            [
                'method' => 'POST', 'path' => '/api/cache/patches/check-updates', 'auth' => $public,
                'summary' => 'Lists every patch newer than the given version, in version order (bases included).',
                'params' => [['current_version', true, 'string', 'e.g. 1.0.57']],
                'responses' => [
                    ['200 Updates', <<<'JSON'
{
  "has_updates": true,
  "current_version": "1.0.57",
  "latest_version": "1.0.59",
  "patches": [
    {"id": 60, "version": "1.0.58", "path": "patches/delta_1.0.57_1.0.58.zip", "size": 120044, "file_count": 2},
    {"id": 61, "version": "1.0.59", "path": "patches/delta_1.0.58_1.0.59.zip", "size": 482133, "file_count": 3}
  ]
}
JSON],
                    ['200 Up to date', <<<'JSON'
{"has_updates": false, "current_version": "1.0.59", "latest_version": "1.0.59"}
JSON],
                ],
                'notes' => ['Cache-Control: public, max-age=300. Server cache key patch_check_updates_<version> (300 s).'],
            ],
            [
                'method' => 'GET', 'path' => '/api/cache/patches/{id}/download', 'auth' => $public,
                'summary' => '302 redirect to the patch zip; the file is never streamed by PHP.',
                'params' => [['id', true, 'path', 'cache_patches.id from /latest.']],
                'responses' => [
                    ['302 Found', 'Location: https://cdn.aragonrsps.com/patches/delta_1.0.58_1.0.59.zip'],
                    ['404', <<<'JSON'
{"error": "Patch file not found on disk."}
JSON],
                ],
                'notes' => [
                    'The target is on the Bunny CDN when PATCH_CDN_URL is set (patches/*.zip only), otherwise on this host. It must stay https: Java does not follow https to http redirects.',
                    'An unknown id gives Laravel\'s default 404.',
                ],
            ],
            [
                'method' => 'POST', 'path' => '/api/cache/patches/download-combined', 'auth' => $public,
                'summary' => '302 redirect to one zip that brings the given version up to date.',
                'params' => [['from_version', true, 'string', '0.0.0 for a fresh install.']],
                'responses' => [
                    ['302 Found', 'Location: https://cdn.aragonrsps.com/patches/combined_0.0.0_1.0.59.zip'],
                    ['404', <<<'JSON'
{"error": "No patches available for the specified version."}
JSON],
                    ['500', <<<'JSON'
{"error": "Combined patch file could not be created."}
JSON],
                ],
                'notes' => [
                    'from_version 0.0.0 gives combined_0.0.0_<latest>.zip.',
                    'Any other version works only when exactly one patch is needed (newer patches before a newer base are skipped); otherwise 404. The launcher downloads deltas one by one in that case.',
                    'Each request also deletes leftover combined_from_*.zip files.',
                ],
            ],
        ],
    ],

    [
        'id' => 'cache',
        'icon' => 'fa-hard-drive',
        'title' => 'Cache Files',
        'intro' => 'Read access to the cache files managed under Cache & Patches. Errors are {"error": "...", "message": "..."}.',
        'endpoints' => [
            [
                'method' => 'GET', 'path' => '/api/cache/manifest', 'auth' => $public,
                'summary' => 'The cache manifest written by php artisan cache:generate-manifest (storage/app/manifests/cache_manifest.json), returned as stored.',
                'responses' => [
                    ['404', <<<'JSON'
{"error": "Manifest not found", "message": "Cache manifest has not been generated yet."}
JSON],
                ],
            ],
            [
                'method' => 'GET', 'path' => '/api/cache/download', 'auth' => $public,
                'summary' => 'Builds (or reuses for 24 h) a .tar.gz bundle of cache files and sends it as an attachment, streamed by PHP.',
                'params' => [
                    ['mode', false, 'full (default) | any other value', 'full sends every file; otherwise files / paths filter.'],
                    ['files', false, 'comma-separated', 'Exact file names.'],
                    ['paths', false, 'comma-separated', 'relative_path prefixes.'],
                    ['preserve_structure', false, 'true (default) | false', 'false flattens the archive to file names.'],
                ],
                'responses' => [
                    ['200', 'application/gzip attachment bundle_<md5>.tar.gz'],
                    ['404', <<<'JSON'
{"error": "No files found", "message": "No cache files match your request."}
JSON],
                ],
            ],
            [
                'method' => 'GET', 'path' => '/api/cache/file/{filename}', 'auth' => $public,
                'summary' => 'Sends one cache file as an attachment.',
                'params' => [
                    ['filename', true, 'path', 'Exact file name.'],
                    ['path', false, 'query', 'Exact relative_path, when several files share a name.'],
                ],
                'responses' => [
                    ['404', <<<'JSON'
{"error": "File not found", "message": "Cache file 'main_file_cache.dat2' not found."}
JSON],
                ],
                'notes' => ['Also 404 "File missing" when the row exists but the file is not on disk.'],
            ],
            [
                'method' => 'GET', 'path' => '/api/cache/directory-tree', 'auth' => $public,
                'summary' => 'The cache files as a tree.',
                'responses' => [
                    ['200 OK', <<<'JSON'
{
  "success": true,
  "data": [
    {"type": "directory", "name": "cache", "children": {
      "main_file_cache.dat2": {"type": "file", "name": "main_file_cache.dat2", "size": 52428800, "hash": "9f2c...", "mime_type": "application/octet-stream", "updated_at": "2026-11-18T03:00:05.000000Z"}
    }}
  ],
  "stats": {"total_files": 42, "total_directories": 3, "total_size": 187654321}
}
JSON],
                ],
            ],
            [
                'method' => 'GET', 'path' => '/api/cache/search', 'auth' => $public,
                'summary' => 'Searches file names and paths (substring match).',
                'params' => [
                    ['q', true, 'string', ''],
                    ['type', false, 'all (default) | file | directory', ''],
                    ['extension', false, 'string', 'e.g. dat2'],
                ],
                'responses' => [
                    ['200 OK', <<<'JSON'
{"success": true, "data": [{"id": 7, "filename": "main_file_cache.dat2", "relative_path": "cache/main_file_cache.dat2", "size": 52428800, "file_type": "file", "...": "..."}], "count": 1}
JSON],
                    ['400', <<<'JSON'
{"error": "Query required", "message": "Search query parameter is required."}
JSON],
                ],
            ],
            [
                'method' => 'GET', 'path' => '/api/cache/stats', 'auth' => $public,
                'summary' => 'Totals for the cache files and bundles.',
                'responses' => [
                    ['200 OK', <<<'JSON'
{
  "total_files": 42, "total_directories": 3, "total_size": 187654321,
  "active_bundles": 1, "expired_bundles": 4,
  "last_updated": "2026-11-18 03:00:05",
  "files_by_extension": [{"extension": "dat2", "count": 1, "total_size": "52428800"}],
  "files_by_type": [{"file_type": "file", "count": 42, "total_size": "187654321"}],
  "directory_depth_stats": {"1": 40, "2": 2}
}
JSON],
                ],
            ],
        ],
    ],

    [
        'id' => 'updates',
        'icon' => 'fa-newspaper',
        'title' => 'News & Updates',
        'intro' => 'Published posts only (is_published and published_at not in the future). Extra route throttle: 60/min, and 30/min on a single post.',
        'endpoints' => [
            [
                'method' => 'GET', 'path' => '/api/updates/latest', 'auth' => $public,
                'summary' => 'The three newest posts (pinned first), without hotfixes. Cached on the server for 30 s.',
                'responses' => [
                    ['200 OK', <<<'JSON'
{
  "success": true,
  "updates": [
    {"id": 12, "title": "Winter Event", "slug": "winter-event", "date": "2026-11-15T18:00:00+02:00", "excerpt": "Snow falls on Aragon...", "featured_image": "updates/winter.png", "category": "event", "is_featured": true, "is_pinned": false}
  ]
}
JSON],
                ],
            ],
            [
                'method' => 'GET', 'path' => '/api/updates', 'auth' => $public,
                'summary' => 'Paginated posts, pinned first then newest. Hotfixes are included. Cache-Control: public, max-age=180.',
                'params' => [
                    ['per_page', false, 'integer', 'Default 10, max 50.'],
                    ['page', false, 'integer', ''],
                    ['category', false, 'string', 'Exact match.'],
                    ['featured', false, 'boolean', 'Only featured posts.'],
                ],
                'responses' => [
                    ['200 OK', <<<'JSON'
{
  "success": true,
  "updates": [{"id": 12, "title": "Winter Event", "slug": "winter-event", "content": "{...editor.js json...}", "views": 140, "published_at": "...", "...": "..."}],
  "pagination": {"current_page": 1, "last_page": 3, "per_page": 10, "total": 24}
}
JSON],
                ],
                'notes' => ['Each update is the full row, including content (Editor.js JSON as a string).'],
            ],
            [
                'method' => 'GET', 'path' => '/api/updates/{slug}', 'auth' => $public,
                'summary' => 'One published post as {"success": true, "update": {...full row}}. Counts a view. Cache-Control: public, max-age=300.',
                'responses' => [['404', 'Laravel default 404 when the slug is unknown or unpublished.']],
            ],
        ],
    ],

    [
        'id' => 'vote',
        'icon' => 'fa-check-to-slot',
        'title' => 'Voting',
        'intro' => 'Web routes (session + CSRF token on POST, except the callback). Flow: the player sets a username, clicks a site, the toplist calls back, and the game server pays out through /api/claimVote. Cooldown: 12 hours per username and site, counted from the click. Pages: GET /vote and GET /vote/stats (HTML).',
        'endpoints' => [
            [
                'method' => 'POST', 'path' => '/vote/set-username', 'auth' => 'Session + CSRF',
                'summary' => 'Saves the username in the session.',
                'params' => [['username', true, 'string 1-50, letters, digits, _ and spaces', '']],
                'responses' => [['200 OK', '{"success": true, "message": "Username saved successfully!"}']],
            ],
            [
                'method' => 'POST', 'path' => '/vote/{site}', 'auth' => 'Session + CSRF',
                'summary' => 'Starts a vote: creates a votes row with a unique uid and returns the toplist URL ({sid} and {incentive} filled in).',
                'params' => [
                    ['site', true, 'path', 'vote_sites.id'],
                    ['username', true, 'same rule as above', ''],
                ],
                'responses' => [
                    ['200 Started', '{"success": true, "vote_url": "https://toplist.example/vote/1234?incentive=6740a1f2c3d4e"}'],
                    ['200 Cooldown', '{"success": false, "message": "You can vote again in 11 hours from now"}'],
                ],
            ],
            [
                'method' => 'GET', 'path' => '/vote/user-votes', 'auth' => $public,
                'summary' => 'For each active site, whether this username can vote now. Returns [] without a username.',
                'params' => [['username', false, 'query', '']],
                'responses' => [
                    ['200 OK', <<<'JSON'
[
  {"site": {"id": 1, "title": "RuneLocus", "url": "https://...", "site_id": "1234", "active": true}, "can_vote": false, "time_remaining": "11 hours from now"}
]
JSON],
                ],
            ],
            [
                'method' => 'GET', 'path' => '/vote/callback', 'auth' => 'Toplist postback (no CSRF)',
                'summary' => 'Called by the toplist after a vote. Finds the vote by its uid and sets callback_date, which makes it claimable. Plain-text responses.',
                'params' => [
                    ['uid', true, 'query', 'First of: p_resp (TopG), postback (Top100Arena), callback (RuneLocus), userid (RSPS-List, Arena-Top100), id, user (RSPS100), incentive, uid.'],
                    ['secret', false, 'query', 'When sent, must match VOTE_ARENA_TOP100_SECRET or VOTE_RSPS_LIST_SECRET (if either is configured).'],
                    ['voted', false, 'query', 'When sent, must be 1.'],
                ],
                'responses' => [
                    ['200', 'OK  ·  Vote already processed'],
                    ['400', 'Missing uid parameter  ·  Vote not successful'],
                    ['403', 'Invalid secret'],
                    ['404', 'Vote not found'],
                ],
                'notes' => ['Only GET reaches the callback: a POST to /vote/callback is caught by POST /vote/{site} and returns 404.'],
            ],
        ],
    ],

    [
        'id' => 'client',
        'icon' => 'fa-download',
        'title' => 'Client Downloads',
        'intro' => 'Launchers uploaded under Client > Launchers. Web routes, no auth.',
        'endpoints' => [
            [
                'method' => 'GET', 'path' => '/download/{os}/{version}', 'auth' => $public,
                'summary' => 'With CLIENT_CDN_URL set: 302 redirect to the CDN copy (<cdn>/storage/clients/<file>). Without it: streams the file as an attachment. 404 when the client is unknown, disabled or missing on disk. Both launchers follow the redirect and check the manifest SHA-256.',
                'params' => [
                    ['os', true, 'windows | minimal | standalone', ''],
                    ['version', true, 'string', ''],
                ],
            ],
            [
                'method' => 'GET', 'path' => '/manifest.json', 'auth' => $public,
                'summary' => 'Newest enabled launcher per OS.',
                'responses' => [
                    ['200 OK', <<<'JSON'
{
  "latest": {"windows": "2.1.0"},
  "files": [
    {"os": "windows", "version": "2.1.0", "url": "https://aragonrsps.com/storage/clients/client_windows_2.1.0.exe", "size": 4194304, "hash": "<sha-256>", "changelog": "..."}
  ]
}
JSON],
                ],
                'notes' => ['public/manifest.json is rewritten whenever a launcher is added, changed, toggled or deleted, and that static file is what the web server serves; the route only answers when the file is missing. URLs point at the storage link, not /download.'],
            ],
            [
                'method' => 'GET', 'path' => '/play', 'auth' => $public,
                'summary' => 'The download page (HTML) with the latest launcher per OS.',
            ],
        ],
    ],

    [
        'id' => 'wiki',
        'icon' => 'fa-book-open',
        'title' => 'Wiki Data Import',
        'intro' => 'The game\'s wiki export script sends its data here (NPCs, drop tables, items). Each upload is a full snapshot, stored as a draft; an owner reviews and publishes it in Wiki Data. The bundle format is specified in the remaster repo, docs/wiki/api/wiki-data-export.md; the site plan is docs/wiki-plan.md.',
        'endpoints' => [
            [
                'method' => 'POST', 'path' => '/api/wiki/import', 'auth' => 'Authorization: Bearer WIKI_IMPORT_TOKEN',
                'summary' => 'Stores a wiki data bundle (schemaVersion 1) as a draft import.',
                'params' => [
                    ['body', true, 'JSON', 'The bundle: schemaVersion, source {branch, commit}, generatedAt, counts, npcs, dropTables, items. Optional fields read: npcs[].category, items[].isBond.'],
                    ['Content-Encoding', false, 'header', 'gzip, optional. At most 20 MB after decompression.'],
                ],
                'responses' => [
                    ['201 Draft stored', '{"importId": 4, "status": "draft", "changes": {"npcs": {"added": 0, "changed": 2, "removed": 1}, "dropTables": {...}, "items": {...}}}'],
                    ['200 Same bundle', '{"importId": 4, "status": "unchanged"}'],
                    ['401', '{"error": "Unauthorized"}'],
                    ['422', '{"errors": ["dropTables[0].drops[0].itemId 99999 is not in items.", ...]}'],
                ],
                'notes' => [
                    '"unchanged" means the decompressed body has the same SHA-256 as the newest import.',
                    '"changes" compares with the import published at upload time. Validation errors are capped at 100.',
                    'An empty WIKI_IMPORT_TOKEN in .env turns the endpoint off (401). Rate limiting does not apply in practice (see Known issues), so the token must be long and random.',
                    'Same import from a file on the server: php artisan wiki:import bundle.json [--publish].',
                ],
            ],
        ],
    ],

    [
        'id' => 'webhooks',
        'icon' => 'fa-bolt',
        'title' => 'Payment Webhooks',
        'intro' => 'Set these URLs in the PayPal and Coinbase dashboards. Every event is written to order_events and order_logs (see Payment Logs).',
        'endpoints' => [
            [
                'method' => 'POST', 'path' => '/api/webhooks/paypal', 'auth' => 'None (signature not verified)',
                'summary' => 'PayPal order and capture events.',
                'events' => [
                    ['CHECKOUT.ORDER.APPROVED', 'Captures the order with PayPal; on COMPLETED marks it paid and tracks promotion spending.'],
                    ['PAYMENT.CAPTURE.COMPLETED', 'Verifies the capture with PayPal, marks the order paid, tracks spending and runs team payouts. Already-paid orders only re-run payouts.'],
                    ['PAYMENT.CAPTURE.DENIED', 'Marks the order failed.'],
                    ['PAYMENT.CAPTURE.REFUNDED / REVERSED', 'Marks the order refunded.'],
                    ['*PAYOUTS*', 'Logged only.'],
                ],
                'responses' => [
                    ['200', '{"success": true, "message": "Order marked as paid"}'],
                    ['200 Unknown order', '{"success": true, "message": "Order not found - logged for review"}'],
                    ['400', '{"success": false, "error": "Invalid webhook payload"}'],
                    ['500', '{"success": false, "error": "Webhook processing failed"}'],
                ],
                'notes' => ['Other 400s: "Missing resource ID", "Capture verification failed". Unhandled events: 200 "Event logged but not processed".'],
            ],
            [
                'method' => 'POST', 'path' => '/api/webhooks/coinbase', 'auth' => 'X-CC-Webhook-Signature',
                'summary' => 'Coinbase Commerce charge events. The signature is HMAC-SHA256 of the raw body with COINBASE_WEBHOOK_SECRET.',
                'events' => [
                    ['charge:confirmed', 'Marks the order paid and tracks promotion spending (no team payouts).'],
                    ['charge:failed / charge:canceled', 'Marks the order failed.'],
                    ['charge:resolved', 'Marks the order refunded.'],
                    ['charge:pending, others', 'Logged only.'],
                ],
                'responses' => [
                    ['200', '{"success": true, "message": "Webhook processed successfully"}'],
                    ['400', '{"success": false, "error": "Invalid signature"}'],
                ],
                'notes' => ['Also 400 "Missing charge ID", 200 "Order not found - logged for review", 500 "Webhook processing failed".'],
            ],
        ],
    ],

];
