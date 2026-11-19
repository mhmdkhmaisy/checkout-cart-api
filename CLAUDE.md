# CLAUDE.md

Laravel 10 (PHP 8.1+, MySQL) backend for the **Aragon RSPS** game server: donation store, cache/patch distribution for the game launcher, voting, promotions, client downloads and an owner-only admin panel. Production is https://aragonrsps.com. `README.md` is the long-form reference; parts of it are outdated (noted below).

## Layout

- `routes/web.php`: public pages (`/store`, `/vote`, `/promotions`, `/payment`, `/login`) and the admin panel under `/admin` (middleware `auth` + `owner`, i.e. user rights = 4).
- `routes/api.php` (prefix `/api`, `api` throttle = 60/min per IP):
  - Checkout `POST /api/checkout`, PayPal/Coinbase return URLs, webhooks `POST /api/webhooks/{paypal,coinbase}`.
  - Game-server claims `GET /api/claim/{username}`, `GET /api/claimVote/{playerName}` (middleware `claim.auth`).
  - Public cache/patch endpoints for the launcher under `/api/cache` (see below), updates feed under `/api/updates`.
- `app/Http/Controllers/Admin/CacheFileController.php`: very large controller holding the cache file manager, chunked uploads, archive extraction **and** all patch endpoints (both `/admin/cache/patches/*` and `/api/cache/patches/*` point at it).
- `app/Services/CachePatchService.php`: builds base/delta/combined patch zips and `public/patches/manifest.json`, merges patches.
- `app/Console/Commands/GenerateCacheManifest.php` (`cache:generate-manifest`): rebuilds the cache manifest and generates a new patch when files changed. Run after uploads/deletes and daily at 03:00 (`app/Console/Kernel.php`).
- Other services: `PromotionManager`, `PayoutService` (PayPal revenue-share payouts), `DiscordWebhookService`, `WebhookService`.
- Root `*.md` files other than README/this file are one-off fix notes from past sessions; root `*.php`/`*.sql` scripts are ad-hoc DB diagnostics. Neither is part of the app.
- `tests/Unit` holds the only PHPUnit tests (wiki drop odds and page references; `vendor/bin/phpunit`); `tests/performance` holds k6 load tests.

## Local development

XAMPP on Windows: `C:\xampp\htdocs\checkout-cart-api`, served at `http://localhost/checkout-cart-api/public/`, PHP at `C:\xampp\php\php.exe`. Common commands: `php artisan migrate`, `php artisan cache:generate-manifest`, `php artisan queue:work` (queue is `database`).

## Cache patch system

Patch zips live in `public/patches/` (README's `storage/app/cache/patches` section is stale) and are tracked in the `cache_patches` table (`CachePatch` model):
- `base_<v>.zip`: first/full patch. `delta_<from>_<to>.zip`: changes since the previous version. `combined_0.0.0_<latest>.zip`: everything, for fresh installs.
- Versions are semver-like (`1.0.59`). Once there are 15 deltas (`PATCH_THRESHOLD`), they can be merged into a new base.
- "Latest" means newest by `created_at`, not highest version (`CachePatch::scopeLatest`).

Launcher-facing endpoints (public, no auth):
- `GET /api/cache/patches/latest`: `{latest_version, patches:[{id, version, is_base, size, file_count, created_at}]}`. Cached under key `patch_latest_version` for 300s and sent with `Cache-Control: public, max-age=300`.
- `POST /api/cache/patches/check-updates` (`current_version`): cached per version as `patch_check_updates_<v>`.
- `GET /api/cache/patches/{id}/download` and `POST /api/cache/patches/download-combined` (`from_version`): **302 redirect** to the zip, never stream it.
- `clearPatchCaches()` clears these caches after uploads, merges and deletes, but only for versions 0.0.0 to 3.0.0 for `check-updates`.

The game launcher is a separate Java repo (`com.aragon.net.CacheUpdateManager`, `API_URL = https://aragonrsps.com`). It reads `/latest`, then downloads either the combined zip (fresh install) or each newer delta by id, following the 302s with `HttpURLConnection`. It parses `/latest` with Gson and fails on any non-JSON 200 body, and Java will not follow an `https` → `http` redirect, so download redirects must stay `https`.

## Patch CDN (Bunny), added 2026-11-18

Patch zips are served from the Bunny CDN pull zone at `https://cdn.aragonrsps.com` (CNAME to `Aragon-RSPS.b-cdn.net`, origin `https://aragonrsps.com`, Force SSL on, 30-day cache).
- `CachePatch::publicUrlFor($path)` builds every patch download URL. When `PATCH_CDN_URL` (`config('app.patch_cdn_url')`) is set **and** the path is `patches/*.zip`, it returns the CDN URL; otherwise `url($path)` on this host. Both download redirects use it (`public_url` accessor and `downloadCombinedPatches`).
- Production `.env` has `PATCH_CDN_URL=https://cdn.aragonrsps.com`. Leave it empty to send downloads back to the host (run `php artisan config:cache` after changing it if config is cached).
- A Bunny edge rule blocks every CDN request whose URL does not match `*/patches/*.zip`, so pages, `/admin`, `/api` and `manifest.json` return 403 on the CDN. New CDN-served file types need that rule widened.
- The launcher needed no change; only redirect targets moved. `/api/cache/patches/latest` is still answered by the host.
- If a zip is replaced under the **same file name** (e.g. a patch version deleted and recreated), purge it in Bunny or players get the old cached copy.
- If Bunny is down: players already on the latest version are unaffected (`/latest` is on the host). Players needing a patch get a failed download (launcher timeouts 10 s connect, 30 s read), then a Retry / Continue prompt (`Client.waitForCacheUpdate`); Continue plays on the old cache, and the local version is only written after all patches apply, so nothing is corrupted. Fresh installs have no usable cache. Fallback for a long outage: empty `PATCH_CDN_URL` in production `.env` and run `php artisan config:cache`; downloads go back to the host (slower, 6 MB/s I/O limit) with no launcher change.

## Aragon Reforged preview (rebrand, launching 2027)

Owner-only preview of the redesigned site, added 2026-11-19. Everyone else always gets the current design.
- Switch: "Reforged preview" button at the bottom of the admin dashboard (`components/reforged-toggle`, included in `admin/dashboard.blade.php`; the preview bar's "Turn off" also works on every page), saved per account in `users.reforged_preview`; `POST /admin/reforged-preview`.
- `App\Http\Middleware\ReforgedPreview` (web group): for owners (rights 4) with the flag on, views resolve from `resources/views/reforged/` first and fall back to the current ones. Preview responses get `Cache-Control: private, no-store` and `X-Robots-Tag: noindex`. `?classic=1` shows the current design for one request.
- Redesign a page by creating the same view name under `resources/views/reforged/` (e.g. `reforged/layouts/public.blade.php`, `reforged/home.blade.php`, later `reforged/admin/layout.blade.php`). Keep the original sections/stacks so pages work in both designs.
- Reforged-only pages go in the `reforged` route group (`reforged.only` middleware: 404 unless previewing); `/reforged` lists the Reforged templates.
- Templates: `@reforged ... @else ... @endreforged`, or `$reforged`. Every Reforged layout includes `components.reforged-preview-bar`.
- Assets (public, guessable): `public/assets/reforged/` (`logo.png` 184x158, `emblem.png` 64, `icon.png` 32, `reforged.css`).
- Design system (`reforged.css`): full rebrand, not a recolour. `rf-*` components (chamfered `rf-btn`, riveted steel `rf-panel` with `rf-panel-head/body`, `rf-heading`, `rf-tag`, inventory `rf-slot` for 32px item sprites from `public/assets/items/` shown 2x pixelated) plus a compatibility section that restyles the current site's classes (`glass-card`, `btn-*`, `form-*`, utilities) so pages not rebuilt yet still fit. Fonts: Cinzel (display), Inter (body), Silkscreen (small pixel labels). The Reforged layout has an optional full-width `@section('hero')`.
- Rebuilt so far: layout (top bar, header, footer with Jagex disclaimer), `reforged/home.blade.php`, `reforged/store/index.blade.php`, `reforged/vote/index.blade.php` (same `/vote/*` endpoints and element ids as the current page; site cards show locked until a username is set), `reforged/vote/stats.blade.php` (Vote Hiscores), `reforged/play.blade.php`, `reforged/updates/index.blade.php` + `show.blade.php` (news; article content still comes from `UpdateRenderer`, styled through `.rf-prose`), `reforged/payment/success.blade.php` + `cancel.blade.php` (shared partials in `reforged/payment/partials/`; the PDF receipt is unchanged), `reforged/auth/login.blade.php` (same `POST /login` form; `/login` is guest-only, so preview it at `/reforged/login`, `?error=1` for the error state), `reforged/store/terms.blade.php` (legal text copied word for word from `store/terms.blade.php`; keep both in sync). `reforged/admin/layout.blade.php` (all 44 admin pages unchanged: same Tailwind CDN with the `dragon-*` colour names remapped to the Reforged palette in its `tailwind.config`, same helper classes, sections and `scripts` stack; chrome in `public/assets/reforged/reforged-admin.css`; off-canvas sidebar under 1024px). Events stay dormant for now (events will be hosted on Discord), so no Reforged events page. Inner pages use `@section('hero')` with an `rf-pagehead` banner.
- Reforged store keeps the current store's element ids, `/store/*` endpoints and the exact `POST /api/checkout` payload (`user_id`, `payment_method`, `items[product_id,name,price,quantity]`, `currency`); verify that payload after any change. Players claim purchases in-game with `::claimdonation`.
- The preview uses live data: store purchases, votes and claims are real.
- Routes and config are cached locally (`bootstrap/cache`), probably on production too: after route changes run `php artisan route:cache`.

## Wiki (in progress, private until the Reforged launch)

Replaces the fan wiki (`WIKI_URL`) at launch. Plan, phases and decisions: `docs/wiki-plan.md`. Game data comes from the remaster repo's export script (spec: `Aragon-remaster/docs/wiki/api/wiki-data-export.md`, sample `sample-bundle.json`).
- Phase 1 (done 2026-11-19): `POST /api/wiki/import` (Bearer `WIKI_IMPORT_TOKEN`, optional gzip) and `php artisan wiki:import <file> [--publish]` both go through `App\Services\Wiki\WikiImporter` (validation in `WikiBundleValidator`, diff in `WikiDiff`). Each import is a full snapshot in `wiki_imports` + `wiki_npcs` / `wiki_drop_tables` / `wiki_drops` / `wiki_items` (rows carry `import_id`); one import is `published`, older ones `superseded`. Owners review, publish, roll back and discard at `/admin/wiki/imports` ("Wiki Data" in the sidebar).
- Wiki pages read data only through `App\Services\Wiki\WikiData` (singleton, published import only).
- Phase 2 (done 2026-11-19): `/wiki`, `/wiki/search`, `/wiki/npc/{id}`, `/wiki/item/{id}` (`WikiController`), behind `wiki.access` (`WikiAccess`: owners and `users.wiki_editor` accounts until `WIKI_PUBLIC=true`, 404 for everyone else, no-store + noindex). Owners add editors at `/admin/wiki/editors` (creates a rights-0 account if the username is new); editors log in at `/login` and land on `/wiki`, get 403 on `/admin`, and see the current design only (the Reforged preview is owner-only).
- Views (classic wiki layout since 2026-11-20): every wiki page extends `wiki/layout.blade.php` (navigation sidebar `wiki/partials/sidebar`, page tabs `wiki/partials/tabs`, top search, one article sheet with a serif title, infobox floated right, bordered tables, a categories bar). One set of views serves both designs: the layout extends `layouts.public` (the Reforged layout for previewing owners) and adds `wk-reforged` plus `reforged-wiki.css` when `$reforged`. There are no `reforged/wiki/*` views; don't add any (they would only reach previewing owners). Bodies and blocks are in `wiki/partials` and `wiki/blocks` (`wk-*` classes, `public/assets/wiki/wiki.css`, shell section at the end; Reforged in `public/assets/reforged/reforged-wiki.css`). `/wiki/manage/*` uses the same layout (`wiki/manage/layout` puts its tabs in the top bar). Drop odds are coloured by rarity band (`DropOdds::rarity`, same limits in `drop-odds.js`). Below 1000px the sidebar is a drawer behind the "Wiki menu" button.
- Odds: `App\Services\Wiki\DropOdds` (PHP) and `public/assets/wiki/drop-odds.js` (the drop-rate calculator) implement the server's roll; both run the shared cases in `tests/Unit/drop-odds-cases.json` (`vendor/bin/phpunit`, `node tests/Unit/drop-odds.test.mjs`). Change all three together.
- Phase 3 (done 2026-11-19): written pages. Tables `wiki_pages` (slug, type article/npc/item + `subject_id`, `title_from_data`, markup `content`, category, draft/published, soft deletes), `wiki_page_revisions` (every save), `wiki_slugs` (old addresses, 301), `wiki_categories`. Save only through `App\Services\Wiki\WikiPages` (revisions, slug redirects, edit-conflict check). Text is wiki markup rendered by `WikiMarkup` (escapes everything; `[[links]]`, `{{data blocks}}` via `WikiBlocks`); see the plan, section 5, for the syntax.
- Public: `/wiki/{slug}` (catch-all, keep it the last wiki route; reserved first segments in `WikiPage::RESERVED_SLUGS`), `/wiki/category/{slug}`; `/wiki/npc/{id}` and `/wiki/item/{id}` redirect to the written page when one exists. NPC/item pages get their infobox and table automatically unless the text places them. Drafts are visible to editors only.
- Editing: `/wiki/manage` (`WikiManageController`, `WikiCategoryController`, middleware `wiki.edit` = owners and editors, also after launch): pages list, editor with live preview, history with line diffs (`LineDiff`), restore, recent changes, categories, image upload. Only owners can delete pages.
- Visual editor (2026-11-20, the default; "Wiki text" tab keeps the markup editor `editor.js`): ProseMirror source in `resources/js/wiki-editor/`, built with `npm install` + `npm run build:wiki-editor` into the committed `public/assets/wiki/visual-editor.js` (production needs no Node; rebuild and commit after changing the source). It reads and writes the same markup through `markup.js`, a JS copy of `WikiMarkup`'s grammar: change `WikiMarkup`, `markup.js` and `tests/Unit/wiki-markup-cases.json` together and run `npm run test:wiki-editor` plus the PHP render check (`docs/wiki-plan.md`, section 5). Markup escapes: `\` before punctuation is literal, `***x***` is bold italic. Link names and red links come from `POST /wiki/manage/resolve`.
- Phase 4 (done 2026-11-20): upkeep, in `App\Services\Wiki\WikiUpkeep`. `/wiki/manage/review` lists pages using ids missing from the published import, red links (wanted pages), NPC/item pages whose own title differs from the game name, and drafts. Publishing an import (`WikiImporter::publish`, admin and `wiki:import --publish [--stubs]`) renames `title_from_data` pages to the game's name (slug follows only if it was made from the old title) and, with the "stub pages" box, creates draft pages with no text for NPCs and items new since the previous import (items only if equipment or dropped). The import review page lists pages that use ids the import removes. Revisions made by an import have no user.
- Lists (`WikiLists`, `WikiListController`): `/wiki/list`, `/wiki/list/{name}` (`WikiLists::LISTS`: teleport groups, slayer, pets, bonds, rare-drops, elite-drops), `/wiki/list/slot/{slot}`; sorted and paged server-side (`?sort=&dir=`, 200 a page). Pages embed one with `{{list name=pets}}` / `{{list slot=ring}}` (first 50 rows).
- `wiki:prune-imports [--keep=10] [--dry-run]` deletes superseded imports beyond the newest 10 (never the published one or drafts); scheduled weekly, Sunday 04:00.
- Next: phase 5 (launch, 2027): `config/cache.php`, guide pages, `WIKI_PUBLIC=true`, `WIKI_URL=/wiki`, public caching, sitemap; see the plan.

## Production host

FastComet shared hosting (LiteSpeed, cPanel, DNS on FastComet nameservers, no Cloudflare). The account has a ~6 MB/s disk I/O limit, which is why large downloads go through the CDN. In November 2026 some players got a non-JSON 200 from `/latest`; the suspected cause is a host security/bot check, but that was never confirmed. Production also returned `X-RateLimit-Remaining: 60` on every request, because the repo has no `config/cache.php`: cache and rate limiter fall back to a store that keeps nothing, so `CACHE_DRIVER` is ignored, no throttle ever returns 429 and `Cache::remember` never caches (confirmed locally 2026-11-19).

## Conventions

- Don't commit `.env`; document new settings in `.env.example`.
- `Model::create()` ids: `PerformanceServiceProvider` used to log a metric row after every query, which replaced the id of the row just inserted (hence the old "cached auto-increment" workaround in `CheckoutController`). Fixed 2026-11-19 by skipping metrics for `INSERT` queries; keep it that way.
- Cache endpoints are consumed by already-installed launchers: keep response shapes and status codes backward compatible.
- The admin API docs page content is in `resources/views/admin/partials/api-docs-data.php` (checked against the code 2026-11-19, including a Known issues list); update it when an endpoint changes.
