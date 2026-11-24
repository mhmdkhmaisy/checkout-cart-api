# Account Storage: plan (for approval, nothing built yet)

Written 2026-11-23. **Status (2026-11-24): the website part is built** (section 9); the game-server part is not
started. Goal: an owner gives any player one or more items (id + amount) from `/admin`; the
game server picks them up on its own, without the player typing a command, and the site records exactly
what was delivered and when.

## 1. What exists today (read before designing)

### Game server (`Aragon-remaster/game-server`)

- HTTP layer: `com.aragon.game.net.http`. `HttpClient.request()` returns an `HttpRequestBuilder`
  (`.url().get()/.post().header().jsonBody().connectTimeout().readTimeout().onResponse().enqueue()`).
  `enqueue()` puts an `HttpTask` (plain `HttpURLConnection`, default 5 s connect / 5 s read, UTF-8 body)
  on `HttpClientQueue` (capacity 1000).
- `HttpClientQueue` creates a pool of 3 threads but submits **one** processing loop, so in practice all
  site requests run **one at a time** on `HttpClientWorker-1`. A slow request delays every `::claim` and
  `::claimdonation` behind it.
- Requests per call: `types/ClaimRequest` (`GET /api/claim/{username}`) and `types/ClaimVoteRequest`
  (`GET /api/claimVote/{username}`), Gson parsing into a result object, header `ARAGON-AUTH:
  GameConstants.AUTH_KEY` (a constant in the source) plus `X-Client-IP` for donations.
- The callback runs on the HTTP worker; `CommandPacketListener` hops back to the game thread with
  `TaskManager.submit(new Task(1) { ... stop(); })`, looks the player up again by name
  (`World.getPlayers().search`) and gives up if they logged out.
- Items: `Player.giveItem(id, amount)`: Taxbags 10835 and Mob tickets 7629 go to the currency pouch,
  then inventory, then the item's bank tab, then the current tab. If everything is full it only prints an
  error and a staff message: **the item is lost and the caller cannot tell** (returns `void`).
- `LootTracker.reward(player, Source.OTHER, "Vote Reward", -1, itemId, amount)` is how vote rewards are
  logged; donation claims don't log there.
- Periodic jobs: `TaskManager.submit(new Task(ticks, false) { execute() })` on the game thread (e.g. the
  30 s leaderboard task in `GameLoader.finish()`, tick = 600 ms, so 50 ticks = 30 s).
- Saving: `PlayerSaving.save(player)` saves one player synchronously; `World.savePlayers()` all.

### Site (this repo)

- `routes/api.php`: `Route::middleware('claim.auth')` group with `GET /api/claim/{username}` and
  `GET /api/claimVote/{playerName}` (`Api\ClaimController`).
- `claim.auth` = `SecureClaimMiddleware`: compares header `ARAGON-AUTH` with `config('app.rsps_server_key')`
  / `RSPS_SERVER_KEY`, 401 otherwise.
- `claim()`: in one transaction, reads paid unclaimed `orders` for `orders.username` (a game name string,
  not `users.id`), expands bundles, sets `order_items.claimed/claimed_at/claim_ip`, writes an `OrderEvent`,
  returns the items. `claimVote()`: same with `votes.claimed`.
- Both mark rows claimed **before** the game server has given anything. If the response is lost (5 s
  read timeout while the site is slow, the player logs out, the server restarts), the rows are claimed and
  nothing was given. Account Storage must not copy that.
- Players are identified by game username everywhere; `users` only holds site logins (owners, wiki
  editors). So a grant targets a **game username**, not a site account.

## 2. Design choice: one sync request with acknowledgements

Options considered:

| Design | Requests per cycle | Item lost if response lost? | Item given twice? |
|---|---|---|---|
| A. Claim-and-lock (site marks delivered when it sends, like `::claimdonation`) | 1 | **yes** | no |
| B. Two calls: `pending?names=` then `POST confirm ids` | 2 (when something is pending) | no | possible if confirm is lost, unless the server dedups |
| **C. One `sync` call that carries last cycle's acks and returns new pending rows** | **1** | **no** | **no** (server-side dedup, below) |

**Pick C.** Each cycle the game server sends one `POST` that says "these ids were delivered since last
time, these are deferred, these players are online"; the site first records the acks, then answers with the
pending rows for the online names. Confirming rides on the next fetch, so it costs no extra request, and a
row is only marked delivered after the server reports it actually gave it.

At-least-once delivery from the site becomes exactly-once in game with a small per-player record (section
5.3): the server remembers which grant ids it already gave, in the player's own save file, so it never gives
a row twice even if an ack is lost, and a crash that rolls back the items also rolls back that record.

## 3. Database (site)

New table `account_storage_items` (one row = one item id + amount, delivered all at once):

| Column | Type | Notes |
|---|---|---|
| `id` | bigint pk | the grant id the game server acks |
| `username` | string(50), index | game name, stored as typed (lookup is case-insensitive, see below) |
| `username_key` | string(50) | `strtolower(trim(str_replace(['+','_'],' ',username)))`, used for matching; index `(status, username_key)` |
| `item_id` | unsigned int | |
| `amount` | unsigned int | 1 to 2,147,483,647 (Java `int`) |
| `item_name` | string(100) nullable | snapshot from `wiki_items` at grant time, for display only |
| `batch_id` | char(26) / uuid | groups the rows added in one admin form submit |
| `note` | string(255) nullable | reason shown in admin history (and optionally to the player) |
| `status` | enum `pending`, `delivered`, `cancelled` | |
| `created_by` | fk `users.id` | the owner who added it |
| `sent_count` | smallint, default 0 | how many syncs returned this row (diagnostics) |
| `last_sent_at` | timestamp nullable | |
| `deferred_reason` | string(50) nullable | last reason the server couldn't give it (e.g. `full`) |
| `delivered_at` | timestamp nullable | |
| `delivered_world` | string(50) nullable | `server_id` from the sync, for a future second world |
| `cancelled_by` / `cancelled_at` | nullable | |
| timestamps | | |

Status rules:
- `pending` -> `delivered` only through a sync ack. `pending` -> `cancelled` only from the admin.
- `delivered` and `cancelled` never go back to `pending` (re-grant instead, it's a new row and a new id).
- Ack for a `cancelled` row (owner cancelled it while it was already in flight to the game): the server
  really gave it, so the row becomes `delivered` and keeps `cancelled_by`/`cancelled_at`; history shows
  "delivered after cancel". The truth wins over the intent.
- Ack for an unknown id, a `delivered` id or an id whose `username_key` doesn't match the name sent with
  it: ignored (and echoed back as acked so the server stops resending it), logged.

Audit trail: reuse the `OrderEvent`-style idea with a small `account_storage_events` table
(`item_id`/row id, event `granted|sent|deferred|delivered|cancelled`, payload JSON, created_at) or simply
the columns above plus `Log::info`. The columns are enough for the admin page; recommend skipping the extra
table unless the owner wants a full trail.

## 4. API (site)

Both inside the existing `Route::middleware('claim.auth')` group (same `ARAGON-AUTH` key, no new secret).

### `POST /api/storage/sync`

Request (JSON):
```json
{
  "server_id": "world1",
  "online": ["Aragon", "Big Mike", "..."],
  "delivered": [{"id": 101, "username": "Aragon"}, {"id": 102, "username": "Aragon"}],
  "deferred": [{"id": 103, "username": "Zezima", "reason": "full"}]
}
```
Site, in one transaction:
1. `delivered`: `UPDATE ... SET status='delivered', delivered_at=now(), delivered_world=? WHERE id IN (?)
   AND username_key = <key of the name sent> AND status IN ('pending','cancelled')`, one statement per
   distinct name (or one statement plus a PHP-side name check).
2. `deferred`: set `deferred_reason` (no status change).
3. Pending: `SELECT id, username, item_id, amount, note FROM account_storage_items WHERE status='pending'
   AND username_key IN (<online keys>) ORDER BY id LIMIT 500`, then `sent_count+1, last_sent_at=now()` for
   those ids.

Response:
```json
{
  "success": true,
  "acked": [101, 102, 103],
  "items": [{"id": 104, "username": "Aragon", "item_id": 14484, "amount": 1, "note": "Event prize"}],
  "more": false,
  "next_sync": 30
}
```
- `acked` = every id the site has now finished with (delivered, unknown, already delivered) **plus**
  deferred ids it recorded, so the server can clear them from its outgoing lists.
- `more: true` when the 500-row limit cut the list (the server syncs again on the next tick instead of
  waiting).
- `next_sync` lets the site slow the server down later without a game update (server clamps to 10..300 s).
- Always a JSON body with `success`; on validation error 422 JSON, on exception 500 JSON (the server keeps
  its outgoing acks and retries next cycle).

Validation / size limits: `online` max 2,000 names, each max 50 chars; `delivered` + `deferred` max 2,000
entries; ids integers; body capped (reject > 256 KB). Usernames compared through `username_key`, the same
normalisation the game uses (`+` from URL style, spaces, case-insensitive), so "Big Mike" / "big+mike"
match.

Why the online list instead of "return all pending and let the server filter": it keeps offline players'
rows out of every response, and the list is tiny (300 names ≈ 5 KB). The query is one indexed `IN` lookup.

No separate "confirm" endpoint is needed. An optional `GET /api/storage/pending/{username}` could back a
player command later (section 6); not part of v1.

### Rate limits

- One request every 30 s by default = 2,880 a day, a few ms each on the indexed table, no cache needed
  (nothing here relies on `Cache::remember` or queues, which don't work on production).
- **Risk to note:** all game-server calls (`::claim`, `::claimdonation`, sync) come from one IP, and the
  `api` group throttles 60/min per IP. Today that limiter never fires (no `config/cache.php`), but when the
  cache store is fixed in the wiki launch phase, a busy hour of `::claim` plus sync could hit 429. Plan: give
  the `claim.auth` routes their own limiter keyed on the server key (e.g. 600/min) or exclude them from the
  `api` throttle, in the same change.

## 5. Game server

### 5.1 New request type

`com.aragon.game.net.http.types.StorageSyncRequest` next to `ClaimRequest`, same style: builds the JSON
with Gson (not `JSONBuilder`, arrays of objects are easier with Gson), `POST`s with `ARAGON-AUTH` and
`Content-Type: application/json`, `connectTimeout(5000)`, `readTimeout(10000)`, parses into a
`SyncResult(success, acked, items, more, nextSync, message)`. Any non-JSON or non-2xx body = failed sync
(same defensive parsing as `ClaimRequest.parseResponse`).

### 5.2 `AccountStorage` service (one class, game thread owns all state)

- Started from `GameLoader.finish()` as a `TaskManager.submit(new Task(1, false) {...})` that counts down to
  the next sync (default 50 ticks = 30 s; `next_sync` from the site changes it). Nothing blocks the game
  thread: the task only builds the request body (online names, outgoing acks) and calls `enqueue()`.
- `AtomicBoolean inFlight`: never enqueue a sync while the previous one hasn't answered (with one HTTP
  worker, a stuck site would otherwise pile syncs up in front of players' `::claim` commands). A failed sync
  backs off: 30 s, 60 s, 120 s, max 5 min, logged once per outage, not every cycle.
- Outgoing lists `pendingAcks` (delivered) and `pendingDeferred`, kept until an `acked` list from the site
  contains them; they are resent on every sync until then.
- The callback (HTTP worker) does nothing but `TaskManager.submit(new Task(1) {...})` back to the game
  thread, exactly like `::claimdonation`; that task applies `acked`, then delivers `items`.
- `Set<Long> inFlightIds` of rows already handed to the game thread and not acked yet: skips a row that a
  second response repeats.

### 5.3 Delivering one row (game thread)

For each row: find the player by name (`World.getPlayers().search`, case-insensitive). Skip without acking
if they're gone, not `SessionState.LOGGED_IN`, or still choosing a game mode (`GamemodeSelecter`; exact check to confirm when building) (they'll get it on
a later sync). Then:

1. **Already given?** Each player save gets a small `storageReceived` list of grant ids (persisted in
   `PlayerSaving`/`PlayerLoading` like any other field). If the id is in it, don't give again, just ack.
   Ids leave that list once the site has acked them, so it stays a handful of numbers.
2. **Fits?** New `Player.tryGiveItem(id, amount)` (or `canReceiveItem` + `giveItem`) that returns where the
   item went (`POUCH`, `INVENTORY`, `BANK`) or `NO_SPACE` / `INVALID_ITEM`, using the same order as
   `giveItem` and also checking stack overflow (existing stack + amount > `Integer.MAX_VALUE`). The existing
   `giveItem` is left unchanged for its other 96 call sites.
3. Given: add the id to `storageReceived`, `LootTracker.reward(p, Source.OTHER, "Account Storage", -1, id,
   amount)`, message `@blu@[Account Storage] You received <name> x<amount>` (+ the note if the owner wrote
   one), then `PlayerSaving.save(p)` once after all of that player's rows this cycle, and only **after the
   save** put the ids on `pendingAcks`. So the site only hears "delivered" once the items are on disk.
4. `NO_SPACE`: don't give, put `{id, reason:"full"}` on `pendingDeferred`, message the player at most once
   per 10 minutes: "You have items waiting in Account Storage. Free an inventory or bank slot to receive
   them." The row stays pending and is retried each sync.
5. `INVALID_ITEM` (no definition): defer with reason `invalid_item`; the admin page shows it so the owner
   can cancel. (The admin form should already refuse unknown ids, section 6.)

Why this is exactly-once:
- Response lost / site down: rows stay pending and come back next sync; dedup list stops a double give.
- Ack lost: the server resends it next sync; the site's update is a no-op the second time.
- Game server crashes after giving but before the save: items and `storageReceived` roll back together, no
  ack was sent, the row is redelivered. Crash after save but before the ack: the row comes back, the dedup
  list says "given", it is just acked.
- Two responses carrying the same row: `inFlightIds` and the dedup list.

### 5.4 Logging

- `LootTracker` per item (above), source `OTHER`, name "Account Storage".
- One console line per sync that did something: `[AccountStorage] gave 3 rows to 2 players, deferred 1`;
  failures once per outage with the HTTP status / message.
- Optional: staff message when a grant of a flagged rare item lands (not v1).

## 6. Admin UI (site, `/admin/account-storage`, owner-only)

Under the existing `Route::prefix('admin')->middleware(['auth','owner'])` group, controller
`Admin\AccountStorageController`, views in `resources/views/admin/account-storage/`, sidebar entry
"Account Storage" (it renders in both the current and Reforged admin layout, which share the Tailwind
classes).

- **Give items** form: game username, then rows of item id + amount (add/remove row buttons), optional note.
  Item id field shows the name live from `wiki_items` of the published import (`WikiData`), with a search by
  name. Unknown ids (not in the published import) need an explicit "give anyway" tick, since the wiki only
  holds obtainable items. Amount 1..2,147,483,647. Submits once (one transaction, one `batch_id`); max 50
  rows per submit. Warn if the username has never appeared in `orders`/`votes` (likely a typo), but allow it.
- **Pending** list: all pending rows (username, item + sprite from `public/assets/items`, amount, note, added
  by, added at, times sent, last deferred reason) with **Cancel** per row and per batch. Cancel is a POST with
  confirm; the page says a row already on its way to the game may still be delivered.
- **History**: delivered + cancelled, filter by username / status / date, paginated (50).
- Per-player view: `/admin/account-storage?username=X` shows that player's pending and history.
- Dashboard card (optional): pending count, oldest pending age (a row pending for days points at a full
  bank or a typo).
- Update `resources/views/admin/partials/api-docs-data.php` with `POST /api/storage/sync`.

## 7. Order of work

**Site first** (it can ship dark: nothing calls the endpoint until the game update):
1. Migration `account_storage_items` + model `AccountStorageItem` (scopes `pending`, `forUsernameKey`).
2. `Api\AccountStorageController@sync` + route in the `claim.auth` group + limiter change for the
   `claim.auth` routes; `php artisan route:cache` locally and on production.
3. Admin controller, routes, views, sidebar link.
4. API docs entry; a PHPUnit test for the sync (acks, cancel race, case-insensitive names, limits) if the
   owner wants one (the repo only has unit tests today, this would be the first feature test).
5. Deploy, `php artisan migrate`, test with curl and the server key against a test grant.

**Game server second** (remaster repo):
6. `storageReceived` field in player save/load.
7. `Player.tryGiveItem` (returns the outcome; `giveItem` untouched).
8. `StorageSyncRequest` + `AccountStorage` service + start it in `GameLoader.finish()`.
9. Test against the local site (`http://localhost/checkout-cart-api/public`): give, full inventory + full
   bank, logout mid-cycle, site down, kill the server between give and save.

## 8. Risks and open points

- **Base URL**: `ClaimRequest` hardcodes `https://aragonrsps.com`; the new request should use the same
  constant but a local override is needed for step 9 (one shared `BASE_URL` constant would help).
- **Shared single HTTP worker**: the sync shares one worker with `::claim`/`::claimdonation`. With the
  in-flight guard and 5/10 s timeouts, the worst case is a ~15 s delay on a player claim while the site is
  down. Starting the queue's other two loops (one line in `HttpClientQueue.startProcessing`) would remove
  that, but it changes ordering for existing claims, so leave it as a separate decision.
- **Throttle**: see section 4 (one IP for all game-server calls).
- **Wrong username**: grants to a name nobody uses stay pending forever; the oldest-pending card and the
  typo warning cover it. Name changes in game (if they exist) would strand rows the same way.
- **Unlimited power**: anyone with the owner login or the `RSPS_SERVER_KEY` can mint items. The key is
  already enough to read every claim; keep it out of logs. The admin form could require re-entering the
  password for very large amounts (not v1).
- **Ironman / restricted modes**: decide whether storage items go to every mode (default: yes, owner
  grants are deliberate).
- **Untradeable / per-account items** are given as-is; no special handling.
- Unrelated thing noticed while reading: in the `::claim` vote handler several calls use `player` instead of
  the re-fetched `p` (e.g. `SummerTasks.doProgress(player, ...)`, `player.giveItem(8773, 5)`), so if the
  player relogged during the request those go to the stale object. Worth a separate fix.

## 9. Built on the site (2026-11-24)

- Migration `2026_11_24_000001_create_account_storage_items_table` and model `App\Models\AccountStorageItem`
  (columns as in section 3, plus `deferred_at`; no separate events table: the columns and `Log::info` lines are
  the trail). `AccountStorageItem::key()` is the name matching (lower case, `+`/`_` as spaces, like the game's
  `Misc.formatText`).
- `POST /api/storage/sync` in the `claim.auth` group: `App\Http\Controllers\Api\AccountStorageController` (section 4
  exactly; 413 over 256 KB, 422 on bad input, 500 JSON on errors). Documented on the admin API docs page.
- Rate limit: requests carrying the right `ARAGON-AUTH` key get one shared 600/min bucket instead of 60/min per IP
  (`RouteServiceProvider`). Queries of the sync route are not written to `performance_logs` (`PerformanceServiceProvider`).
- Admin: `/admin/account-storage` ("Account Storage" under Payments in both admin layouts),
  `App\Http\Controllers\Admin\AccountStorageController`: give form (username, up to 50 item rows, note, item names and
  sprites from the published wiki import, search by name; ids not in the wiki data need the "give anyway" tick; a
  warning when the name has no orders, votes or deliveries), counters, pending list with Cancel per row and per batch,
  history filtered by player and status, paginated.
- Sync status (added the same day): every sync also upserts one row per world in `account_storage_sync_status`
  (`AccountStorageSyncStatus`: time, interval told, online count and online name keys; a failure there never fails the
  sync). The admin page uses it for a live "Next delivery check" countdown (last sync + interval, on the server's clock;
  "any moment", then "late" after 15 s, "not syncing" after 2 more intervals), an online/offline tag on each pending item
  (as of the last sync), and `GET /admin/account-storage/status`, which the page asks when the countdown runs out; if
  items were delivered meanwhile it shows a Reload banner (it never reloads by itself, so a half-filled form is kept).
  Cost: one small upsert per sync (the online list is ~5 KB at 300 players).
- After deploying: `php artisan migrate`, `php artisan route:cache` (routes are cached).

## 10. Options to cut the game-server impact further (not decided)

Both only matter while the site is slow or down; the normal cost is one ~100-300 ms request every 30 s on the HTTP
worker thread, never on the game thread.

1. **Sync every 60 s instead of 30 s.** Halves the requests (1,440 a day) and the time the HTTP worker spends on
   them; items arrive up to a minute after an owner gives them. On the site this is one constant
   (`AccountStorageController::NEXT_SYNC`, sent to the server as `next_sync`), so it can be changed later without a
   game update once the server honours `next_sync`.
2. **Use all three HTTP worker threads.** `HttpClientQueue` creates a pool of 3 threads but starts only one processing
   loop, so every site request (`::claim`, `::claimdonation`, the sync) waits for the one before it. Starting the loop
   on all three threads (a one-line change in `HttpClientQueue.startProcessing`) means a stuck sync (up to 15 s:
   5 s connect + 10 s read) can no longer delay a player's claim. It changes the existing claim code (requests no longer
   run strictly in order; nothing in the claim code relies on that order as far as read), so it is a separate decision
   and should be tested with a few claims at once.
