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
- No PHPUnit suite; `tests/performance` holds k6 load tests.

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

## Production host

FastComet shared hosting (LiteSpeed, cPanel, DNS on FastComet nameservers, no Cloudflare). The account has a ~6 MB/s disk I/O limit, which is why large downloads go through the CDN. In November 2026 some players got a non-JSON 200 from `/latest`; the suspected cause is a host security/bot check, but that was never confirmed. Production also returned `X-RateLimit-Remaining: 60` on every request, which suggests its cache store is not persisting (check `CACHE_DRIVER`); unconfirmed.

## Conventions

- Don't commit `.env`; document new settings in `.env.example`.
- Cache endpoints are consumed by already-installed launchers: keep response shapes and status codes backward compatible.
