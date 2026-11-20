# Aragon Wiki: plan

Status: phases 1 (data import and admin review), 2 (read side in both designs, wiki editors) and 3 (written pages) built 2026-11-19; phase 4 (upkeep: review queue, renames and stubs on publish, derived lists, pruning) built 2026-11-20; phase 5 (launch) not started.
Goal: a wiki at `/wiki` on this site that replaces the fan wiki (`WIKI_URL`, `https://aragon-wiki.pages.dev/`) at the Reforged launch in 2027.
Until then only admins can open it. It exists in both designs, current and Reforged.

Data source: the game's export bundle, specified in the remaster repo at `docs/wiki/api/wiki-data-export.md` (schema version 1, with `sample-bundle.json` and `make_sample.py`).
This plan is the Laravel side of that spec. The export script stays in the remaster repo. Guide pages (`docs/wiki/guide`) are out of scope for now.

## 1. Access until launch

- "Admins" means owners (`rights = 4`), the only admin level that exists (`User::isOwner`), plus the wiki editors below.
- New middleware `wiki.access`:
  - While `WIKI_PUBLIC=false` (config `wiki.public`, default false), anyone who isn't an owner or a wiki editor gets a **404**, not a 403. Nobody learns the wiki exists, which matches `reforged.only`.
  - At launch, set `WIKI_PUBLIC=true` and run `config:cache`; no code change.
- While private, every `/wiki` response is sent with `Cache-Control: private, no-store` and `X-Robots-Tag: noindex, nofollow`, the same as the Reforged preview. This keeps LiteSpeed from caching an owner's page and serving it to everyone.
- Nav:
  - The public "Wiki" button keeps pointing at the fan wiki.
  - Owners and wiki editors get an extra "Wiki (preview)" link in both layouts (owners also in the admin sidebar).
  - At launch, `WIKI_URL` becomes `/wiki` and the extra link goes.
### Wiki editors

Decided 2026-11-19: trusted staff or players can edit before launch, without admin access.

- **The flag:** new column `users.wiki_editor` (bool, default false), separate from `rights`. Being an editor gives no other access, and `/admin` stays owner-only.
- **Granting it:** owners grant and remove it on a small `/admin/wiki/editors` page (look up an account by username, toggle), and every change is logged.
- **Who passes `wiki.access`:** owners and wiki editors. Everyone else gets 404 until launch.
- **Editing area:** `/wiki/manage/*`, outside `/admin`, with middleware `wiki.edit` (owner or editor). It holds:
  - pages (create, edit, publish, revisions),
  - categories,
  - image uploads,
  - the review queue.
- **Owner only**, under `/admin/wiki/*`:
  - data imports (review, publish, roll back),
  - the editor list,
  - deleting pages for good.
  - The import token never reaches editors.
- **Publishing pages:** editors can publish pages, as on a normal wiki. Every save is a revision, and `/wiki/manage/changes` lists recent edits, so you can see and restore anything. Pre-publish approval can be switched on later with a per-page `needs_review` state if editors misuse this.
- **Design:** the Reforged preview is owner-only, so **editors see the wiki in the current design**. Both designs get the same blocks and data, so what they write shows the same way in Reforged.
  - If you later want editors to preview Reforged too, `ReforgedPreview::shouldPreview` would allow `wiki_editor` on `/wiki` routes only.
- **Unreleased content:** editors see Reforged data before players do. Anything that must stay secret, even from them, goes on the exporter's hide list.

## 2. Both layouts

**Changed 2026-11-20:** the wiki now has a classic wiki layout (like the big game wikis, in our colours): a navigation sidebar (main page, lists, random page, monster and item lists, categories, editing tools), "Page/Monster/Item" and "Read/Edit/History" tabs on top of one article sheet, search in the top bar, a serif title with "From the Aragon Wiki", the infobox floated right with the text wrapping around it, bordered tables, drop odds coloured by rarity band, and a categories bar at the bottom. NPC and item data pages get a generated first sentence. Under 1000px the sidebar becomes a drawer.

- Every wiki page, including `/wiki/manage/*`, extends **one** layout, `resources/views/wiki/layout.blade.php`, which extends `layouts.public`. For owners previewing Reforged that is the Reforged layout, and the wiki layout adds `wk-reforged` and `reforged-wiki.css` when `$reforged` is set. So there are **no** `reforged/wiki/*` views any more (the earlier copies with an `rf-pagehead` hero were removed).
- (Before 2026-11-20: `wiki/*` extended the current layout and `reforged/wiki/*` copies extended the Reforged one, each with its own heading.)
- The blocks (infobox, drops table, stats, dropped-by) and page bodies are partials in `wiki/blocks/` and `wiki/partials/`, **shared by both designs** (built 2026-11-19; this replaced the idea of a Reforged copy of each block). They use `wk-*` classes: `public/assets/wiki/wiki.css` styles them for the current design, and `public/assets/reforged/reforged-wiki.css` (loaded after it when previewing Reforged) restyles them as Reforged panels, slots and tags. So a change shows in both designs at once; only the CSS differs per design.
- Don't create `reforged/wiki/*` views unless a design really needs different markup: the preview's view lookup would pick them for owners only.
- Controllers stay design-agnostic and pass the same variables to both. `?classic=1` works as everywhere else.
- `/wiki` is **not** inside the `reforged` route group: it must work in the current design too.

## 3. Data: imports

The import never writes page text (spec). Data and pages are separate.

### Tables

Every data row carries `import_id`. Each import is a full snapshot, and rollback only moves the "published" pointer.

| Table | Columns (beyond `id`, timestamps) |
|---|---|
| `wiki_imports` | `status` (draft, published, superseded, discarded), `schema_version`, `source_branch`, `source_commit`, `generated_at`, `sha256` (unique), `counts` json, `changes` json (diff against the published import at upload time), `published_at`, `published_by` |
| `wiki_npcs` | `import_id`, `npc_id`, `name`, `examine`, `combat`, `hitpoints`, `armor`, `max_hit`, `size`, `attack_speed`, `aggressive`, `attackable`, `respawn_ticks`, `slayer_level`, `drop_table_key`; unique (`import_id`, `npc_id`) |
| `wiki_drop_tables` | `import_id`, `key`, `drop_rate_rule`, `npc_ids` json; unique (`import_id`, `key`) |
| `wiki_drops` | `import_id`, `table_key`, `sort`, `item_id`, `min`, `max`, `chance`, `kind`, `rare`; index (`import_id`, `item_id`) for "dropped by" |
| `wiki_items` | `import_id`, `item_id`, `name`, `description`, `stackable`, `tradeable`, `slot`, `is_weapon`, `two_handed`, `attack_speed`, 18 bonus columns, `crit_chance`, `crit_damage`, `drop_rate`, `double_drop`, `aoe`, `hit_count`, `requirements` json; unique (`import_id`, `item_id`) |

- The bonuses get real columns, not json: the spec guarantees all 18 keys, and sorting and filtering ("best strength amulet") needs columns.
- `odds` is not stored. It is derived from `chance`, with one formula in PHP.
- `WikiData` (service) answers every read for the **published** import: `npc($id)`, `item($id)`, `dropsFor($npcId)`, `droppedBy($itemId)`, lists. Pages never query by `import_id` themselves.
- Keep the last 10 imports and prune older superseded or discarded ones (artisan command `wiki:prune-imports [--keep=10] [--dry-run]`, scheduled weekly). A full export is a few MB, a few thousand rows per import.

### `POST /api/wiki/import`

- **Auth:**
  - `Authorization: Bearer <WIKI_IMPORT_TOKEN>`, compared with `hash_equals`. Empty token in `.env` means the endpoint is off (401).
  - Throttling won't help: `config/cache.php` is missing, so the limiter keeps nothing (see CLAUDE.md). The token is the only protection, so it must be long and random.
- **Body:**
  - Read `php://input` and `gzdecode` it when `Content-Encoding: gzip`, since Laravel doesn't decompress request bodies.
  - Refuse over 20 MB decompressed.
  - Check production limits first: FastComet `post_max_size`, and whether LiteSpeed or the host's security rules let a multi-MB authenticated POST through. That host security check is the same one suspected in the `/latest` incident.
- **Replies:**
  - SHA-256 of the decompressed body equals an existing import → `200 {importId, status:"unchanged"}`.
  - Otherwise validate every rule in the spec (references, unique ids and keys, counts, `schemaVersion === 1`, known `dropRateRule` / `kind` / `slot` values) → `422 {errors:[...]}`, capped at 100 messages.
  - Then insert in one transaction with chunked inserts (500 rows), compute `changes` against the published import, and return `201 {importId, status:"draft", changes}`.
- **Docs:** add the endpoint to `resources/views/admin/partials/api-docs-data.php` (new "Wiki" section), add `WIKI_IMPORT_TOKEN` and `WIKI_PUBLIC` to `.env.example`, and update CLAUDE.md.
- **Local test:** `php artisan wiki:import <file>` runs the same importer from a file, so the remaster `sample-bundle.json` can be loaded without HTTP. The command is also the fallback if the host blocks large POSTs.

### 3a. Two additions to the export spec (schema version 1, optional fields)

Found in the remaster server code; both are additive, so `schemaVersion` stays 1 and the website treats a missing field as `false` / `null`. They need adding to `wiki-data-export.md` and the export script in the remaster repo.

- `items[].isBond` (bool): `NPCDrops.isBond(id)`. Needed for the `bondsOnly` odds and for a "bonds" list.
- `npcs[].category` (string or null): the NPC's teleport group from `TeleportRegistry.forNpcId(id).getCategory()` (`MONSTERS`, `ZONES`, `BOSSES`, `GROUP_BOSSES`, `ELITE`, `GLOBAL`), with `GLOBAL` also for `GlobalBossRegistry.isGlobalBoss(id)`; `null` when it has no teleport. This is the same grouping the server uses for drop broadcasts, so "Bosses" on the wiki means what it means in game. Version 1 lists "where each monster lives" as later work; this is only the group, not the location.
- Added 2026-11-20: `npcs[].teleports` (the teleport menu entries leading to the NPC: tab, name, group and requirement rows from `TeleportFactory` / `EliteZones`) and `npcs[].killRequirements` (`KillCountDataFactory` kill gates). Stored as JSON in `wiki_npcs.teleports` / `kill_requirements` and shown in the NPC infobox under "How to get there"; the spec in the remaster repo lists the exact shape.

### Admin review (`/admin/wiki/imports`)

- List: status, branch, commit (short), generated time, counts, change summary.
- Draft view, the diff against what is published:
  - Added, changed and removed NPCs, drop tables and items.
  - For changed rows, a field-by-field before/after, for example `maxHit 330 → 350`, or drop `16465` `1/2501 → 1/2001`.
- **Publish** marks the draft published and the old one superseded, in one transaction. Options when publishing:
  - "Create stub pages for new NPCs/items with no page", unchecked by default because a full export has many minor items.
  - Show the pages that use ids this import removes. They are listed afterwards in the review queue (section 5).
  - Built 2026-11-20: stubs are draft pages with no text, `title_from_data` on, for NPCs and items in the import but not in the previously published one, that have no page (deleted pages count, so a deleted page never comes back). Items only when they have a slot or are dropped by an NPC. The checkbox shows the counts. `wiki:import --publish --stubs` does the same.
  - Every publish (and roll back) renames `title_from_data` pages to the game's current name, as a revision with a note and no user. The slug follows only when it was made from the old title, so hand-picked slugs stay; the old slug redirects.
- **Roll back:** publish any older import again.
- **Discard** a draft.

## 4. Pages

| Table | Columns |
|---|---|
| `wiki_pages` | `slug` unique, `title`, `type` (article, npc, item), `subject_id` int nullable (NPC or item id; unique per type), `title_from_data` bool (title follows the game name), `content` (wiki markup, section 5), `summary` (one line, for search and lists), `category_id` nullable, `status` (draft, published), `created_by`, `updated_by`, soft deletes |
| `wiki_page_revisions` | `page_id`, `title`, `content`, `user_id`, `note`, `created_at`: every save, for history and restore |
| `wiki_slugs` | old slug → `page_id`, so renames 301 to the new URL |
| `wiki_categories` | `name`, `slug`, `sort` (Bosses, Zones, Slayer, Equipment, Pets...) |

- **Linked by id, not name:**
  - An NPC or item page stores `subject_id`. When the game renames something, a page with `title_from_data` takes the new name on the next publish, and the old slug goes to `wiki_slugs`.
- **URLs:**
  - `/wiki` (main page: categories, recent changes, search).
  - `/wiki/{slug}`.
  - `/wiki/search?q=` searches page titles and summaries plus published NPC and item names.
  - `/wiki/npc/{id}` and `/wiki/item/{id}` redirect to the linked page. With no page, they show a data-only page: infobox and table, "no article yet". So every exported NPC and item is reachable even without an author.
  - `/wiki/list/{list}` for derived lists (section 6).
- **Default layout:** an NPC or item page shows its infobox and main table (drops for an NPC, stats for an item) unless the author placed those blocks, as the spec requires.
- **Drafts:**
  - Draft pages and the stub pages from publishing are visible only to owners and editors (`/wiki/manage`).
  - Once the wiki is public, a draft page shows 404 to players.

## 5. Editor and blocks

- **Changed while building phase 3 (2026-11-19): pages are wiki markup, not Editor.js JSON.** The news editor turned out to be ~750 lines of custom inline JavaScript (not Editor.js), and `UpdateRenderer` is built for owner-written news. Markup gives readable revisions and line diffs, makes the spec's `{{drops npc=3224}}` blocks native, and lets fan-wiki text be pasted in.
  - Syntax (`App\Services\Wiki\WikiMarkup`, also shown in the editor's help): `## Heading`, `**bold**`, `*italic*`, `` `code` ``, lists (`-`, `1.`, nested by 2 spaces), `> [!tip]` / `> [!warning]` notes, `| tables |`, `---`, `![caption](url)` (uploads or https only), `[text](https://...)`, `[[Page title]]`, `[[npc:3224]]`, `[[item:16629|text]]`, and `{{infobox|drops|stats|droppedby npc=/item=}}` on their own line.
  - Everything typed is escaped; only those constructs make HTML (checked against script, `javascript:` links and image injection).
  - The editor (`/wiki/manage/pages/...`, `public/assets/wiki/editor.js`): toolbar, live server preview with a red-link count, link and data-block pickers (search NPCs, items and pages through `GET /wiki/manage/lookup`), image upload to `public/assets/wiki-uploads/Y/m/` (gitignored, 4 MB, jpg/png/gif/webp), unsaved-changes warning, Ctrl+S.
  - Saving on top of a newer revision is refused (`WikiEditConflict`); the editor keeps their text.
  - Images and galleries (2026-11-20): `![caption](url)` may also use the committed `/assets/wiki/images/...` folder (guide renders). Image lines written with no blank line between them form one gallery row. Inside tables, the `|` of a `[[target|text]]` link no longer splits the cell (`WikiMarkup::splitCells`, same in `markup.js`).
  - Guides from the repo: `resources/wiki/*.wiki` + `php artisan wiki:page <file> --stubs` (see CLAUDE.md).
  - Back to the repo: `php artisan wiki:export` writes pages edited on the site into their .wiki files; `wiki:page` won't overwrite such a page without `--force` (`synced_revision_id`).
  - Escapes (added 2026-11-20 for the visual editor): a backslash before any ASCII punctuation is that character as text (`\*`, `\[`, `\{`, `\|` inside table cells), and `***text***` is bold italic. The visual editor writes these whenever typed text would otherwise turn into markup.
- **Visual editor (2026-11-20), the default.** ProseMirror, source in `resources/js/wiki-editor/`, built by `npm run build:wiki-editor` (esbuild) into the committed `public/assets/wiki/visual-editor.js` (~300 KB, ~97 KB gzipped, loaded only on the edit page). Production needs no Node.
  - Same page, two modes: "Visual" and "Wiki text" tabs above the editor (choice remembered per browser, `localStorage` `aragon-wiki-editor-mode`). The page is still saved as markup: the visual editor parses the text field (`markup.js`, a JS copy of `WikiMarkup`'s grammar) and writes markup back after a short idle delay and always before saving or switching modes. A page nobody edited in visual mode is sent back byte for byte; edited pages may get normalised spacing (renders the same).
  - Fidelity tests: `tests/Unit/wiki-markup-cases.json` (30 cases), `npm run test:wiki-editor` (parse → write → parse is stable), then `node tests/Unit/wiki-markup-roundtrip.test.mjs --dump <file>` and `php tests/Unit/wiki-markup-roundtrip.php <file>` (PHP renders the original and the rewritten markup the same). Change `WikiMarkup`, `markup.js` and the cases together.
  - Features: toolbar (undo/redo, text style, bold/italic/code, link, lists with indent/outdent, note boxes, image, table, data block, Insert menu, shortcut help), a table bar inside tables, "/" menu on an empty line, typing shortcuts (`## `, `- `, `1. `, `> `, `> [!tip] `, `---`, `**x**`, `*x*`, `` `x` ``, `[[` opens link search, `{{` opens data blocks), link popover (pages, monsters, items, web address, red-link page) and a bubble on links, data blocks drawn by the server like the page (lazy, one request per distinct block) with a Change popover using the shared picker, images by upload, paste or drop with an editable caption, red/draft/removed link marks and game names for `[[npc:]]`/`[[item:]]` through `POST /wiki/manage/resolve`, copy gives markup. Toolbar state updates once per frame; the markup write-back and word count run when the browser is idle.
- **Internal links:**
  - `[[Page title]]` or `[[npc:3224]]` / `[[item:16629]]` inside paragraphs become links.
  - Unknown targets are shown as red links, and those pages are listed in the review queue.
- **Blocks for version 1:**
  - `infobox npc=` / `infobox item=`.
  - `drops npc=`: always / main / extra groups in the server's order, with quantity, odds, a rare badge, the item icon and a link to the item.
  - `stats item=`: the bonus table (only for items with a combat bonus). The special numbers (drop rate, double drops, crit chance and damage, area of effect, hits per attack) are a "Bonuses" group in the item infobox (`WikiFormat::specialStats`).
  - `droppedby item=`: every NPC and odds.
  - `list name=... | slot=...` (section 7).
  - `recipe make=<id> needs=<id>[x<amount>],... [lost=<ids>|all] [rate=<%>] [mark=<id>]` (2026-11-20): an item upgrade drawn as a card: ingredient slots with amounts (fire mark on the ones lost on a failure), arrow, result, then "Always works" or the success chance and what a failure costs. `mark` highlights the item whose page it is on ("Used to make"). Item articles use it for "How to make" and "Used to make".
- **Removed ids:** a block whose id is not in the published import shows "No longer in the game". Its page goes into the review queue, along with red links and pages whose subject was renamed. The review queue is `/wiki/manage/review`, open to editors.
  - Built 2026-11-20 (`WikiUpkeep::queue`): sections "No longer in the game" (page subject or any `[[npc:]]` / `[[item:]]` / `{{block npc= item=}}` id missing from the published import), "Wanted pages" (red-link titles, most linked first, with a Create link), "Renamed in the game" (NPC/item pages with their own title that differs from the game name; `title_from_data` pages are renamed automatically) and "Drafts" (stubs marked). It is worked out on each visit from the page texts, so there is nothing to keep in sync.
- **Icons:**
  - `public/assets/items/<id>.png` currently has 394 icons; others get a placeholder slot.
  - The full icon export ("not in version 1" in the spec) is a separate job. Plan for icons at `public/assets/wiki/items/<id>.png`, so it never collides with the store's sprite folder.

## 6. Odds and drop-rate calculator

- **One PHP class, `DropOdds`**, implements the spec table:
  - `normal`, `none`, `bondsOnly` and `elite`. Bonds are the server's fixed `NPCDrops.BOND_IDS` list (1464, 19935, 16453, 17743, 19936, 16454, 17840, 16455, 19938, 5020); the website reads them from an `isBond` item field (section 3a), never a copy of the list.
  - Thanksgiving global bosses (Turkey Tyrant, Pilgrim Tyrant) ignore drop rate even on bonds; the exporter already gives them `none`.
  - `extra` entries are never boosted, and `always` drops every kill.
- **The same formula in a small JS module.** The drops table has a "Drop rate %" input that recalculates the odds column in place (0 by default, saved in localStorage).
- **Unit tests for `DropOdds`.** The repo has no PHPUnit suite, so this adds a minimal `phpunit.xml` and `tests/Unit`.
  - Cases: chance 2500 at D 0/50/100 for each rule, and the "floor(...) = 0 → every kill" edge.
  - This is the one place where a wrong number would quietly mislead players.
- **Wording:** "Odds shown are the table's base odds; pets, perks, double drops and other effects aren't included", as the spec asks.

Built in phase 2 from the server code (remaster `NPCDrops`), which differs from the export spec in two places: an entry is guaranteed when `floor(chance / (1 + D/100))` is **1 or less** (the spec says 0), so a chance of 1 is every kill even at 0%; and Elite commons are at least 1 in 3 (the spec says they follow `none`). The spec in the remaster repo should be corrected to match.

## 7. Derived lists (no author)

Built from the published import: `/wiki/list/pets` (slot `PET`), `/wiki/list/slot/{slot}` (all rings, all capes...), `/wiki/list/rare-drops`, `/wiki/list/slayer` (NPCs with `slayerLevel` > 0), `/wiki/list/bosses` and the other teleport groups (from the NPC `category` field, section 3a).

- Sortable columns: client-side for lists under about 500 rows, otherwise paginated server-side.
- Each list is also a block (`{{list slot=RING}}`), so authors can embed one in a page.
- Built 2026-11-20 (`WikiLists`): `/wiki/list` (index), `/wiki/list/{name}` for `bosses`, `group-bosses`, `global-bosses`, `elite`, `zones`, `monsters`, `slayer`, `pets`, `bonds`, `rare-drops`, `elite-drops`, and `/wiki/list/slot/{slot}` (`ring`, `full-helmet`...). Sorting and paging are **always server-side** (`?sort=&dir=`, 200 rows a page): one code path, no script, and it works the same for 20 or 2,000 rows. Item lists show the main bonuses and how many monsters drop the item; drop lists show the odds with the drop-rate calculator. The block form is `{{list name=pets}}` or `{{list slot=ring}}` and shows the first 50 rows with an "All N" link.

## 8. Performance

- Rendering is a few indexed queries per page. Caching rendered blocks under `wiki:<importId>:<block>` would help once the wiki is public, **but** caching does nothing on production until `config/cache.php` exists (CLAUDE.md, rate-limit note).
  - Fix that before launch, or add no cache layer at all. It's not needed while the wiki is owner-only.
- After launch, public wiki pages can send `Cache-Control: public, max-age=300` like `/latest`. Publishing a page or an import changes the content within 5 minutes.

## 9. Build order

1. **Data:** migrations, models, `WikiData`, importer (shared by `POST /api/wiki/import` and `wiki:import`), validation, diff, admin imports list, review, publish and rollback. Load `sample-bundle.json` locally. API docs entry and `.env.example`.
2. **Read side, both designs:** `wiki.access` (owners and wiki editors), the `wiki_editor` flag and `/admin/wiki/editors`, routes, data-only `/wiki/npc/{id}` and `/wiki/item/{id}`, the blocks as partials, `DropOdds` with tests and the calculator. Current and `reforged/` views. Owner nav links.
3. **Pages (built 2026-11-19):** page tables, the `/wiki/manage` page editor (wiki markup, see section 5), revisions and restore, slugs and redirects, categories, `/wiki` main page and search.
4. **Upkeep (built 2026-11-20):** review queue (removed ids, red links, renames), stub creation on publish, derived lists, `wiki:prune-imports`.
5. **Launch (2027):** fix `config/cache.php`, write the guide pages, set `WIKI_PUBLIC=true` and `WIKI_URL=/wiki`, drop the "(preview)" link, add public caching and a sitemap, and redirect popular fan-wiki URLs if their paths are known.

Each phase is usable on its own. After phase 2, owners and editors can already browse every monster's drops in both designs.

## 10. Decisions (2026-11-19)

1. **Editors:** wiki editors exist before launch (`users.wiki_editor`, section 1).
2. **Data:** the wiki is fed from the `remaster` branch, so it shows Reforged numbers, not the live game's, and is ready on launch day.
3. **Bonds:** from the server's `BOND_IDS`, sent as `items[].isBond` (section 3a).
4. **Bosses and groups:** from the NPC's teleport category, sent as `npcs[].category` (section 3a).
5. **Fan wiki content:** undecided. Import or rewrite is chosen before phase 5; nothing earlier depends on it.

## 11. First-time setup on production (whole wiki)

Run once, in this order. The site's code (wiki phases 1 to 4, guides, monster pages, renders) is all on `main`. The wiki stays private: only owners and wiki editors see `/wiki` until `WIKI_PUBLIC=true` at launch.

**A. Host: code, settings, database** (SSH or the cPanel terminal, in the site folder)

1. Get the code:
   ```bash
   git pull
   ```
2. Make an import token (copy the output):
   ```bash
   php -r "echo bin2hex(random_bytes(32));"
   ```
3. Add to the production `.env` (keep `PATCH_CDN_URL` as it is):
   ```
   WIKI_PUBLIC=false
   WIKI_IMPORT_TOKEN=<the token from step 2>
   ```
4. Create the wiki tables (4 wiki migrations; `--force` because production asks for confirmation):
   ```bash
   php artisan migrate --force
   ```
5. Rebuild the caches, so the new routes and `.env` values are used:
   ```bash
   php artisan optimize:clear
   php artisan optimize
   php artisan view:cache
   ```
6. Check: log in as the owner and open `/wiki`. It loads, with no game data yet.

**B. Your PC: game data** (remaster repo, `tools/wiki-export`)

7. Copy `config.example.json` to `config.json` and paste the token from step 2 under `production`.
8. Double-click `export.cmd` (or run `python tools/wiki-export/export.py`). It prints `Stored as draft import <id>` and a link.
   - 401: the token in `config.json` differs from the `.env` one, or step 5 wasn't run after editing `.env`.
   - 422: it lists what the site refused.
9. Open the link (`/admin/wiki/imports/<id>`), check the counts and press **Publish** with the "stub pages" box **unticked**. On the first publish there is no previous import, so every NPC and every dropped or worn item counts as new, and the box would make about 6,700 empty draft pages. Step 10's `--stubs` makes stubs only for the ids the pages link to.

**C. Host: written pages**

10. Load the guides, the monster articles (one per exported monster) and the item articles (one per exported item; they create the Guides, Monsters and Items categories and the linked stubs):
    ```bash
    php artisan wiki:page resources/wiki --stubs
    php artisan wiki:page resources/wiki/monsters --stubs
    php artisan wiki:page resources/wiki/items
    ```
    Load the data (step 9) first: pages and stubs loaded before it are titled from link text and don't follow the game's names.
11. Check: `/wiki`, `/wiki/getting-started`, a monster page such as Yippie (search for it; render in the infobox, one Drops table), and `/wiki/manage/review`. Under wanted pages, "Adventure Tasks" and "Early Bosses" are expected (not written yet).

**D. Host: people and schedule**

12. Add wiki editors at `/admin/wiki/editors`. They log in at `/login` and land on `/wiki`.
13. Make sure the host's cron runs the Laravel scheduler every minute (the 03:00 cache manifest job already needs it). It also runs `wiki:prune-imports` on Sundays at 04:00:
    ```
    * * * * * cd <site folder> && php artisan schedule:run >> /dev/null 2>&1
    ```

**After the first setup**

- **Game data changed:** run `export.cmd` on your PC, then press Publish on the link. From now on the "stub pages" box only adds the NPCs and items that are new since the previous import. If an export would leave out an item a page links to, add it to `tools/wiki-export/show.txt`.
- **Something on the wiki that shouldn't be there:** press **Hide** on its page, or paste ids at `/wiki/manage/hidden`. It stays hidden through every import. To stop the export sending it at all, add it to `tools/wiki-export/hide.txt` in the remaster repo.
- **Item articles after a data change:** in the remaster repo run `item_sources.py`, then `item_articles.py` (new items only; `--overwrite` to redo all) and, after new renders, `thumbs.py`, commit the new `resources/wiki/items` files in the site repo, then `git pull` and `php artisan wiki:page resources/wiki/items` on the host.
- **New or changed `.wiki` files in the repo:** on the host, `git pull`, then the `wiki:page` line for the file or folder. A page edited on the site since its last load is skipped. Run `php artisan wiki:export` first to keep that edit, or `--force` to replace it.
- **Keeping site edits in git:** on the host, run `php artisan wiki:export`, copy the files it lists into the repo, and commit them.
- **Code pulls that change routes or config:** `php artisan optimize:clear`, `php artisan optimize`, `php artisan view:cache`, and `php artisan migrate --force` when there are new migrations.
- **Launch (phase 5, section 9):** fix `config/cache.php`, then set `WIKI_PUBLIC=true` and `WIKI_URL=/wiki` and run `php artisan optimize`.
