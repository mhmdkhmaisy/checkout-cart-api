# Store discounts and themed sales: plan

Status: phases 1 (pricing core) and 2 (themes, admin, order display) built 2026-11-28; phase 3 not started.

Goal: owners run sales on the donation store: a whole store, a category or a single product discounted for a set
period, wrapped in a theme (Black Friday, Winter, Christmas, Fall, Halloween, Easter, Summer, Anniversary, custom)
that changes how the store looks while the sale runs. Prices players pay, PayPal/Coinbase charges and receipts
must all agree.

## 1. What exists today (study)

| Piece | Where | What matters for discounts |
|---|---|---|
| Products | `products` (`Product`): `price` decimal(2), `category_id`, `is_active`, `sort_order`, bundles via `product_items` | One price column, no sale fields. |
| Categories | `categories` (`Category`): name, description, `is_active` | Simple, one level. |
| Store page | `StoreController@index` → `store/index.blade.php` and `reforged/store/index.blade.php` | Both print `$product->price` directly (`.product-price`, `.rf-price`). |
| Basket | Session `cart` (`StoreController@addToCart` etc.) | **Copies the price into the session when added** and totals from that copy. A sale starting/ending while an item sits in the basket would show a stale price. |
| Checkout | `Api\CheckoutController::priceItemsFromDatabase()` | Already ignores the browser's price and prices from the DB. This is the single place where the paid price must be decided: good base. |
| Payment | `createPayPalOrder` (per-item `unit_amount` + `item_total`), `createCoinbaseCharge` (total only) | PayPal requires `item_total` = sum of `unit_amount × qty`, so unit prices sent must already be discounted (or use `breakdown.discount`, see 6). |
| Order records | `orders.amount`, `order_items.price` | Hold only the paid price. No record of the full price or of which sale applied. |
| Receipts / success / cancel pages | `payment/*.blade.php`, `reforged/payment/partials/*` | Show `item->price` and `order->amount`. |
| Promotions | Removed 2026-11-28 (unused, see 12) | Nothing to keep in step with. |
| Payouts | `PayoutService` | Uses PayPal's net amount, so it follows discounts with no change. |
| Claims | `ClaimController` | Game server gets item ids/quantities; price only used for totals. No game-server change needed. |
| Store alerts | `store_alerts` (type, text) | Text banners at the top of the store; a sale banner is a richer cousin of these. |
| Discord | `DiscordWebhookService` + `webhooks.event_type` enum (`update.published`; old `promotion.*` values unused) | Can announce sales with a new event type. |
| Scheduler | `app/Console/Kernel.php` (hourly/daily jobs) | Exists, but sale start/end should not depend on it (see 4). |
| Cache | No `config/cache.php` in the repo → `Cache::remember` never caches on production | Price lookups run their query on every request; must be cheap (they are: see 4). |

## 2. Recommended design in one paragraph

A **sale** (campaign) has a name, a theme, a start and end time and one or more **rules**. A rule is
`scope` (store / category / product) + `target` + discount (percent off, or for products a fixed sale price),
or an **exclusion** (keep this product/category at full price). One service, `App\Services\Store\StorePricing`,
works out the effective price of every product at "now" from the live sales; the store pages, the basket and
checkout all use it, so the shown price and the charged price can't disagree. Orders record the full price,
the paid price and the sale id. The store page reads the live sale's theme to show a banner with countdown,
strike-through prices, "-30%" ribbons and theme colours, in both the current and the Reforged design.

## 3. Data model

### `store_sales`
| Column | Notes |
|---|---|
| `id` | |
| `name` | "Black Friday 2026" (shown to players) |
| `theme` | key from the theme registry (`black_friday`, `winter`, `christmas`, `fall`, `halloween`, `easter`, `summer`, `anniversary`, `custom`) |
| `headline`, `subtitle` | banner text, nullable (theme gives defaults: "BLACK FRIDAY - up to 50% off") |
| `accent_color` | nullable, only for `custom` (or to override a theme) |
| `starts_at`, `ends_at` | datetime in the app timezone (`config('app.timezone')`, Asia/Jerusalem); `ends_at` required (no open-ended sales: avoids forgotten sales) |
| `is_active` | master switch / "End now" |
| `priority` | int, which sale's banner/theme wins when two overlap |
| `show_countdown` | bool |
| `announced_at` | nullable, set when Discord was told (no double posts) |
| timestamps, soft deletes | keep history for reports |

### `store_sale_rules`
| Column | Notes |
|---|---|
| `id`, `sale_id` | |
| `scope` | `store` / `category` / `product` |
| `target_id` | null for `store`, category id or product id |
| `type` | `percent` / `fixed_price` / `exclude` |
| `value` | decimal: percent (1-90) or the sale price; null for `exclude` |

Index `(sale_id)`, `(scope, target_id)`. `fixed_price` only allowed for `product` scope (a fixed price for a
whole category makes no sense). Cap percent at 90 in validation so a typo (`500`) can't give items away; allow
up to 100 only with an explicit "free" confirmation if ever wanted.

### Order columns (migration on existing tables)
- `order_items.original_price` decimal nullable (the full unit price at checkout), `order_items.sale_id` nullable,
  `order_items.discount_percent` decimal nullable (for display: "-30%").
- `orders.original_amount` decimal nullable, `orders.discount_amount` decimal default 0, `orders.sale_id` nullable
  (the sale that contributed most; for reports).
- `order_items.price` and `orders.amount` keep meaning "what was paid", so every existing view, the PDF receipt,
  `ClaimController` and payouts keep working unchanged.

No FK constraints on the order columns (the project removed order FKs on purpose; a sale can be deleted later
without touching orders, and soft deletes keep its name for history).

### Why a campaign + rules, not a `sale_price` column on products
- A real Black Friday is usually "20% off everything, 40% off Cosmetics, Mystery box at $4.99, bonds excluded":
  several rules sharing one name, theme and timer. A column on products can't express that and needs a cleanup
  job when the sale ends.
- Scheduling is free: a sale is "live" when `now` is between its dates. Nothing has to run at midnight.
- History: you can see what Black Friday 2026 sold and duplicate it for 2027.

## 4. Pricing rules (`StorePricing`)

One service, used everywhere a price is shown or charged:

```php
$pricing->for(Collection $products, ?Carbon $at = null): array   // product_id => PriceQuote
PriceQuote { original, final, percentOff, saleId, saleName, ruleType }
$pricing->liveSale(): ?StoreSale     // banner/theme sale (highest priority, then ending soonest)
```

How a product's price is found:
1. Load live sales once per request: `is_active` and `starts_at <= now < ends_at`, with their rules
   (one query + eager load; a handful of rows, fine without a cache). Memoise in the service (singleton).
2. Collect the rules that match the product: `store` rules, `category` rules for its `category_id`,
   `product` rules for its id.
3. No-sale products (`products.no_sale`): `store` and `category` rules never apply; only a `product` rule can.
   Exclusions: an `exclude` rule on the product, or on its category, removes all **broader** rules of the
   **same sale** (store rule for an excluded category; store/category rules for an excluded product). A product
   rule in the same sale still applies ("bonds excluded, except this one bond at 10% off").
4. Of what's left, **the lowest final price wins**; no stacking (20% store + 30% category = 30%, not 44%).
   Recommended over "most specific wins": it never makes a product dearer because someone added a smaller product
   rule, and it's what players expect. Stacking is the classic way stores accidentally sell at 80% off.
5. `final = round(original × (1 − percent/100), 2)` (half up), floor at $0.01, never above `original`.
   A `fixed_price` above the original is ignored (and the admin form refuses it).
6. Optional later: "charm" rounding to .99 per sale (`round_to_99` flag). Not in v1.

Rounding is per unit, then × quantity, exactly as PayPal adds it up, so totals always match.

### Where it plugs in
- `StoreController@index`: pass `$quotes` and `$sale` to both store views.
- Basket: stop trusting the session copy of `price`. `getCart` / `updateCart` / `removeFromCart` / `addToCart`
  re-price the session items through `StorePricing` before returning (keep storing price in the session only for
  backward compatibility). Each line returns `price`, `original_price`, `percent_off`, so the basket can show
  strike-throughs. A sale that ends while a player is in the store simply shows the full price on next basket
  refresh.
- `CheckoutController::priceItemsFromDatabase()`: use `StorePricing` instead of `$product->price`. Keep
  accepting and ignoring the browser's price (log the mismatch as today; during sales a mismatch at the start/end
  boundary is normal, log at info then). The `POST /api/checkout` payload stays exactly the same, so the
  Reforged store and the classic one need no JS change for correctness.
- `Api\ProductController@index` (`/api/products`): add `original_price`, `sale_price`, `percent_off` fields
  (additive, existing fields unchanged) in case the game server or Discord bot reads it.
- Admin manual orders (`admin/orders` create form) stay at whatever amount the owner types.

### Timing
- The price is fixed when the order is created at checkout (pending order holds `price`). A player who checks
  out at 23:59 and pays at 00:03 pays the sale price. That's correct and fair; PayPal has the amount anyway.
- Times are entered in the admin form in the server's timezone (shown next to the fields) and stored in it, like
  every other date in the app; the banner sends `ends_at` as ISO 8601 with its offset and the countdown runs in the
  browser, so players in any timezone see the right "ends in".

## 5. Themes

A **code-side registry** (not a DB table), e.g. `config/store-themes.php` or `App\Support\StoreThemes`:

```php
'black_friday' => [
  'label' => 'Black Friday', 'headline' => 'BLACK FRIDAY', 'icon' => 'fa-tags',
  'colors' => ['accent' => '#f5c542', 'bg' => '#0b0b0d', 'text' => '#ffffff'],
  'effect' => null, 'banner' => 'assets/store/themes/black-friday.png',
],
'winter'    => [... 'effect' => 'snow' ...],
'christmas' => [... 'effect' => 'snow', 'ribbon' => 'gift' ...],
'fall'      => [... 'effect' => 'leaves' ...],
'halloween' => [... 'effect' => 'bats' ...],
'easter', 'summer', 'anniversary', 'cyber_monday',
'custom'    => [... uses the sale's accent_color, no art ...],
```

Why code, not DB: themes need CSS, art and sometimes JS (snow); that's code anyway, and a fixed list keeps the
store looking designed rather than whatever colour was picked at 2 a.m. The `custom` theme covers one-offs.

What a theme changes on the store page (only while a sale is live):
- **Sale banner** above the products (both designs): theme art/gradient, headline, subtitle, "up to X% off"
  (computed from the rules), countdown to `ends_at`. Partial `store/partials/sale-banner.blade.php`, Reforged
  version styled with `rf-*` classes (`reforged/store/partials/sale-banner.blade.php`).
- **Product cards**: old price struck through, new price in the accent colour, a corner ribbon "-30%"
  (`.sale-ribbon`), "SALE" chip on discounted categories in the category bar.
- **Basket**: each line "~~$10.00~~ $7.00", a "You save $X" line above the total.
- **Theme variables**: the page gets `data-sale-theme="winter"` on its wrapper and a `--sale-accent` CSS variable;
  one CSS file `public/assets/store/sale-themes.css` (and a Reforged block in `reforged.css` or a separate
  `reforged-sale.css`). Effects (`snow`, `leaves`) are a tiny canvas script, off when the player has
  `prefers-reduced-motion`, and paused when the tab is hidden.
- Optional: a small sale strip in the site header on every page ("Black Friday sale: 2 days left → Store"),
  in `layouts/public` and `reforged/layouts/public`. Phase 3.

Art: one banner image per theme in `public/assets/store/themes/` (wide, ~1600×300, also a narrow mobile crop).
Can be made later; the banner works with a gradient alone. Follow the art rules in the `aragon-art-review` skill.

## 6. PayPal and Coinbase

- PayPal, recommended: send discounted `unit_amount` per item (what happens automatically once
  `priceItemsFromDatabase` returns sale prices) and put the sale in the item name: "Mystery Box (Black Friday
  -30%)" (PayPal item names max 127 chars; truncate). The buyer sees the reduced prices; totals match by
  construction. No change to capture, webhooks, refunds or payouts.
- Alternative: full `unit_amount` + `breakdown.discount`. Nicer on the PayPal page ("Discount −$6.00") but the
  discount must equal the per-item rounding sum exactly, and refunds of part of an order get harder. Not worth it.
- Coinbase: total only; unchanged. Put "Black Friday sale" in the charge description.

## 7. Admin (`/admin/sales`)

- Sidebar entry "Sales" in the Store group, next to Store Alerts.
- List: name, theme chip, dates, status (Scheduled / Live / Ended / Off), rule count, orders and revenue during
  the sale (from `orders.sale_id`), buttons Edit, Duplicate (for next year's Black Friday: copies rules, asks
  for new dates), End now (sets `ends_at = now`), Delete (soft).
- Create/Edit form:
  - name, theme picker (cards with a preview swatch), headline/subtitle (placeholders show theme defaults),
    start/end (datetime-local + timezone hint), priority, countdown on/off.
  - Rules editor: rows of [Whole store / Category ▾ / Product ▾] [Percent off / Sale price / Exclude] [value].
  - **Live price preview**: a table of every active product with full price, sale price, % off and which rule
    won, computed by the same `StorePricing` (an AJAX `POST /admin/sales/preview` with the unsaved rules). This
    is the main safety net against mistakes.
  - Warnings: overlaps with another sale (dates intersect), a product ending up above 70% off, a rule on an
    inactive product/category.
- "Preview the store as it will look" link: `/store?sale_preview=<id>` for owners only (renders that sale as if
  live, `no-store`), so a scheduled sale can be checked before it starts. Same idea as the Reforged preview.
- Orders admin: show "~~$50.00~~ $35.00 (Black Friday)" on order rows/details when `discount_amount > 0`.
- Dashboard: a "Sale live: Black Friday, ends in 2d 4h" card.

## 8. Discord announcements (optional, phase 3)

- New webhook event types `sale.started` and `sale.ending` (migration extending the `webhooks.event_type` enum,
  same pattern as `2025_11_11_202802_*`), payload built in `DiscordWebhookService` with the theme colour,
  headline, top discounts and the store link.
- Trigger: scheduled command `store:sales-announce` every 5 minutes (needs the host cron to run
  `schedule:run` every minute; check the cPanel cron) that posts for sales that started since the last run and
  have no `announced_at`; "ending soon" 24 h before `ends_at`. Plus an "Announce now" button in the admin for
  when cron isn't trusted. Prices never depend on this job.

## 9. Decisions (owner, 2026-11-28)

1. **Promotions**: not used at all; removed on 2026-11-28 (see 12). Discounts don't depend on them.
2. **No-sale products: yes.** New column `products.no_sale` (bool, default false), a "Never discount" checkbox on
   the product form. Store and category rules skip these products; only a `product` rule naming the product can
   discount it (on purpose, e.g. one bond at 10% off). Meant for bonds and anything players resell in game.
3. **Max discount: 90%.** Rules above 90% (or a fixed price below 10% of the full price) are refused; the admin
   form warns above 70%. No free items.
4. **Overlapping sales: allowed.** Each product gets its single lowest price across all live sales (no
   stacking); the live sale with the highest `priority` (then the one ending soonest) owns the banner and theme.
   The admin form warns when dates overlap another sale.

Still open, not in v1:
- **Per-player limits** (e.g. "one discounted Mystery Box per account"): would need checks per username at
  checkout.
- **Coupon codes** ("AUTUMN10"): `store_sales` can later get a nullable `code` column: a coded sale only applies
  when the code is entered at checkout. Mentioned so the v1 tables don't block it.

## 10. Phases

**Phase 1 (done 2026-11-28; the pure rules are in `SalePriceCalculator`, `StorePricing` loads the sales): pricing core (no visuals beyond the minimum)**
- Migrations: `store_sales`, `store_sale_rules`, order columns, `products.no_sale` (+ checkbox on the product form).
- Models `StoreSale` (`scopeLive`, status accessor), `StoreSaleRule`.
- `StorePricing` service + unit tests (`tests/Unit/StorePricingTest.php`): store/category/product rules,
  exclusions, `no_sale` products, 90% cap, best-price-wins, rounding, floor, fixed price above original ignored, boundaries (starts_at
  inclusive, ends_at exclusive), inactive sale ignored, overlapping sales.
- Checkout uses it; order items/orders store original price, discount and sale id.
- Basket endpoints re-price live.
- Store pages (both designs): strike-through + ribbon.
- Verify: the `POST /api/checkout` payload from both stores is unchanged; PayPal sandbox order shows the
  reduced unit prices and the right total; receipt PDF/success pages show paid prices.

**Phase 2: themes and admin (done 2026-11-28)**
- Theme registry, sale banner partials (classic + Reforged), countdown, CSS, snow/leaves effect.
- `/admin/sales` CRUD, rules editor, live price preview, duplicate, end now, `?sale_preview=`.
- Orders admin shows discounts; dashboard card.
- Update `resources/views/admin/partials/api-docs-data.php` (`/api/products` new fields) and CLAUDE.md.
- Built as: `App\Support\StoreThemes` (12 themes: Black Friday, Cyber Monday, Winter, Christmas, New Year, Spring,
  Easter, Summer, Fall, Halloween, Anniversary, Custom; effects snow, leaves, confetti, embers),
  `store/partials/sale-banner.blade.php` (one partial for both designs; `.is-reforged` styling),
  `public/assets/store/sale-themes.css` + `sale-effects.js`, `Admin\SaleController` + `admin/sales/{index,form}`,
  `admin/partials/order-discount.blade.php` (payment log, orders list, order page, timeline), the dispute PDF line,
  and a dashboard card for the live or next sale.

**Phase 3: reach**
- Discord `sale.started` / `sale.ending`, site-wide header strip, theme banner art, sale reports
  (revenue during sale vs the same period before).

## 11. Risks and how the plan covers them

| Risk | Covered by |
|---|---|
| Shown price ≠ charged price | One `StorePricing` used by pages, basket and checkout; basket re-prices. |
| Typo gives items away | Percent cap, fixed price can't exceed original, live preview, >70% warning. |
| Stacked discounts | No stacking; best single price wins. |
| Sale forgotten and runs forever | `ends_at` required; status shown on dashboard. |
| Sale starts late/early because cron didn't run | Prices are evaluated per request from dates; cron only for Discord. |
| PayPal rejects the order (item_total mismatch) | Per-unit rounding before summing; same numbers sent as stored. |
| Payouts/claims/receipts break | `orders.amount` / `order_items.price` keep meaning "paid"; new columns are additive. |
| Slow store page on production (no cache) | One small indexed query per request, memoised; can add caching later with a TTL up to the next sale boundary. |
| Economy impact of cheap tradeable items | `products.no_sale` (decision 2) and per-sale exclusions. |

## 12. Promotions removed (done 2026-11-28)

Promotions ("spend $X, get a reward") were unused and are gone: the three `trackSpending()` calls in
`Api\WebhookController` (after the order is already saved as paid; nothing else in the payment flow changed), the
promotion cards on both store pages, `/promotions/*` and `/admin/promotions*` routes, `PromotionController`,
`PromotionUserController`, `PromotionManager`, `ExpirePromotions` and its hourly schedule, the `Promotion` /
`PromotionClaim` models, the admin views and sidebar links, the promotion Discord payloads and the `promotion.*`
choices in the admin webhooks forms. Kept: the `promotions` / `promotion_claims` tables (past data) and the
`promotion.*` values in the `webhooks.event_type` enum (no migration, so existing rows stay valid).
