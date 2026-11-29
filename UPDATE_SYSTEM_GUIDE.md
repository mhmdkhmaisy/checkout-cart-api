# Update System Guide

This guide covers how **Updates** (news posts, patch notes, hotfixes) are written, stored, shown on the site and API, and sent to Discord through webhooks.

---

## Table of Contents

1. [Overview](#1-overview)
2. [Key Files](#2-key-files)
3. [Database Schema](#3-database-schema)
4. [Content Format (Block JSON)](#4-content-format-block-json)
5. [Paragraph Formatting Syntax](#5-paragraph-formatting-syntax)
6. [Sections (`custom_section` / `patch_notes_section`)](#6-sections)
7. [Full Example Post](#7-full-example-post)
8. [Rendering on the Website](#8-rendering-on-the-website)
9. [Public API](#9-public-api)
10. [Discord Webhook Sender](#10-discord-webhook-sender)
11. [Example: What Discord Receives](#11-example-what-discord-receives)
12. [Client Update Notification](#12-client-update-notification)
13. [Admin Routes](#13-admin-routes)
14. [Limits, Gotchas and Known Issues](#14-limits-gotchas-and-known-issues)
15. [Importing and Exporting an Update as JSON](#15-importing-and-exporting-an-update-as-json)

---

## 1. Overview

```
 Admin block editor (create/edit.blade.php)
            │  serialize() → { "blocks": [...] }
            ▼
 POST /admin/updates  ──►  UpdateController@store  ──►  updates.content (longText JSON)
                                                              │
         ┌────────────────────────────────────────────────────┼─────────────────────────────┐
         ▼                                                    ▼                             ▼
 UpdateRenderer::render()                          UpdateApiController           UpdateController@sendToDiscord
 (HTML for /updates/{slug})                        (/api/updates/...)            (header → blocks → footer)
                                                                                            │
                                                                                            ▼
                                                                   Webhook rows where event_type = 'update.published'
```

- Content is stored as **block-based JSON** (similar to Editor.js), not HTML.
- The same JSON is turned into **HTML** for the website and into **Discord messages + embeds** for webhooks. Each output has its own converter.
- Sending to Discord is **manual**. An admin clicks *Send to Discord* on the updates list. Publishing an update does **not** post it automatically.

---

## 2. Key Files

| File | Responsibility |
|---|---|
| `app/Models/Update.php` | Eloquent model: auto slug, `published_at` handling, scopes, hotfix relations |
| `app/Http/Controllers/Admin/UpdateController.php` | Admin CRUD, toggles, image upload, import, *Send to Discord* / *Notify Client Update* actions |
| `app/Services/Updates/DiscordUpdateFormatter.php` | Block JSON → ordered list of Discord webhook messages (embeds, galleries, tables). Pure PHP, unit tested in `tests/Unit/DiscordUpdateFormatterTest.php` |
| `app/Services/Updates/DiscordWebhookSender.php` | Posts (`?wait=true`), edits and deletes webhook messages; rate limits and safe retries |
| `app/Services/Updates/UpdateDiscordPublisher.php` | Live send per webhook: post, edit in place or re-post, and record the message ids |
| `app/Services/Updates/DiscordMarkdown.php` + `resources/views/admin/updates/discord-preview.blade.php` | Discord preview page |
| `app/Helpers/UpdateRenderer.php` | Block JSON → HTML (website) |
| `app/Http/Controllers/Api/UpdateApiController.php` | Public JSON API |
| `app/Services/DiscordWebhookService.php` | Looks up active webhooks (cached), sends promotion embeds, clears the cache |
| `app/Models/Webhook.php` | Webhook model (`name`, `url`, `event_type`, `is_active`) |
| `app/Http/Controllers/Admin/WebhookController.php` | Admin CRUD for webhooks (clears the cache on every change) |
| `resources/views/admin/updates/partials/form.blade.php` | The whole editor (form fields + `BlockEditor` JS), shared by `create.blade.php` and `edit.blade.php` (§7.4) |
| `resources/views/admin/updates/index.blade.php` | List, *Send to Discord* and *Notify Client Update* buttons |
| `resources/views/updates/show.blade.php` | Public update page |

---

## 3. Database Schema

### `updates`

| Column | Type | Notes |
|---|---|---|
| `id` | bigint | |
| `attached_to_update_id` | bigint, nullable, FK → `updates.id` (cascade) | Makes this update a **hotfix** of another update |
| `title` | string | required |
| `slug` | string, unique | Generated from the title on create. A `-1`, `-2`… suffix is added if the slug is taken |
| `content` | longText | **Block JSON** (see §4) |
| `excerpt` | text, nullable | Falls back to the first paragraph (150 chars) through `excerpt_or_generate` |
| `featured_image` | string, nullable | |
| `category` | string, nullable | Shown in the Discord header |
| `author` | string, nullable | Shown in the Discord header |
| `meta_description` | text, nullable | max 160 in validation |
| `client_update` | bool | Marks that a new client download is needed |
| `is_published` | bool (default `true`) | |
| `is_featured` | bool | |
| `is_pinned` | bool | Pinned updates sort first everywhere |
| `views` | unsigned bigint | Incremented by `GET /api/updates/{slug}` |
| `published_at` | timestamp, nullable | Set to `now()` automatically when first published. A future date schedules the post (the `published()` scope hides it until then) |

Relations:

```php
$update->hotfixes();          // hasMany(Update, 'attached_to_update_id')
$update->attachedToUpdate();  // belongsTo(Update, 'attached_to_update_id')
```

### `webhooks`

| Column | Type | Notes |
|---|---|---|
| `name` | string | Shown in error messages |
| `url` | string | Discord webhook URL |
| `event_type` | enum | `promotion.created`, `promotion.claimed`, `promotion.limit_reached`, `promotion.expired`, **`update.published`** |
| `is_active` | bool | |

Updates only use webhooks with `event_type = 'update.published'` and `is_active = true`.

### `update_discord_posts`

The live Discord post of each update, **one row per update and webhook** (the latest post only). See §10.8.

| Column | Type | Notes |
|---|---|---|
| `update_id` | FK → `updates.id` (cascade) | |
| `webhook_id` | FK → `webhooks.id` (cascade) | deleting a webhook forgets its posts |
| `message_ids` | JSON array | Discord message ids, in post order |
| `last_action` | string | `sent`, `edited` or `reposted` |
| `first_sent_at` / `last_sent_at` | datetime | |

Model: `App\Models\UpdateDiscordPost`, `$update->discordPosts`.

---

## 4. Content Format (Block JSON)

`updates.content` always looks like this:

```json
{
  "blocks": [
    { "id": "optional", "type": "<block type>", "data": { ... } }
  ]
}
```

### Supported block types

| Type | `data` fields | Website | Discord |
|---|---|---|---|
| `header` | `text`, `level` (2–4) | `<h2>`–`<h4>` | top level: **starts a new embed** with this title; in a section: `## text` |
| `paragraph` | `text` (supports the mini-markdown in §5) | rich text | markdown in the embed text |
| `list` | `items[]`, `style` (`ordered`/`unordered`) | `<ul>`/`<ol>` | `1.` / `•` lines |
| `code` | `code` | `<pre>` | ```` ``` ```` block |
| `image` | `url` (or `file.url`), `caption` | `<img>` | image at the bottom of the current embed; images in a row form a gallery (§10.3) |
| `alert` | `type` (`info`/`warning`/`success`/`danger`), `message` | colored box | `⚠️ message` |
| `callout` | `type` (`info`/`tip`/`warning`/`important`/`new`), `title`, `message` | colored box | `💡 **title**\nmessage` |
| `table` | `data` (array of rows, first row = header) | `<table>` | grid or list, see §10.4 |
| `separator` | — | `<hr>` | top level: starts a new embed |
| `osrs_header` | `header`, `subheader`, `color` | styled banner | top level: new embed titled `header`, `*subheader*` as its first line |
| `patch_notes_section` | `children[]` | red "Patch Notes" box | red embed `🔧 PATCH NOTES` |
| `custom_section` | `title`, `tag`, `color`, `children[]` | colored box with tag badge | embed `[TAG] Title` in the section's colour |
| `quote`, `delimiter`, `raw` | — | rendered as a paragraph | `>` quote / `✦ ✦ ✦` / text with HTML removed |

---

## 5. Paragraph Formatting Syntax

`paragraph.data.text` is plain text with a small markdown dialect. Both `UpdateRenderer::formatRichText()` (web) and `DiscordUpdateFormatter::formatParagraph()` (Discord) parse it **line by line** (`\n`). Blank lines are dropped on both:

| Syntax | Website | Discord |
|---|---|---|
| `# Heading` / `## Heading` / `### Heading` | `<h2>` / `<h3>` / `<h4>` (one level down) | passed through (Discord headings) |
| `- item` or `* item` | `<ul><li>` | `• item` |
| `  - nested` (2 spaces per level) | nested `<ul>` | `  • nested` (indented) |
| `**bold**` | `<strong>` (primary color) | passed through (Discord bold) |
| `*italic*` | `<em>` | passed through (Discord italic) |
| `` `code` `` | highlighted `<code>` | passed through (Discord inline code) |
| `> quoted line` (consecutive `>` lines form one quote) | `<blockquote>` (left border) | passed through (Discord quote) |
| `>>> text` (quotes this line and **every line after it** in the paragraph) | one `<blockquote>` | passed through (Discord multi-line quote) |
| any other line | `<p>` | plain line |

Quote contents use the same formatting, so a quote can hold lists, headings, bold and so on (`> - item`, `> **Note:** …`). A `>` in the middle of a line (`5 > 3`) is just text.

HTML is escaped on the website (`e()`), so raw HTML in a paragraph shows up as text.

> **Note: a paragraph can do the job of other components.** Because paragraph text understands headings, bullet lists, nested lists, bold, italics and inline code, a single `paragraph` block can replace separate `header` and `list` blocks. You can write a whole section's text as **one paragraph** instead of stacking header + list + paragraph components. It renders the same on the website and in Discord, and it is much easier to write by hand or paste into the importer (§15). See the sections-only example in §15.3.

Example paragraph text:

```text
## Combat Changes
- **Dragon claws** special attack now deals `+5%` damage
- Whip accuracy adjusted
  - PvM: unchanged
  - PvP: *slightly reduced*
Thanks for all the feedback!
```

---

## 6. Sections

Sections are **container blocks**. Their `data.children` array holds normal blocks. The admin editor (§7.4) creates a nested `BlockEditor` for each section (`initializeNestedEditor`). Nested editors run with `allowSections = false`, so **sections cannot be nested inside sections**.

### `custom_section`

```json
{
  "type": "custom_section",
  "data": {
    "title": "New Boss: The Ember Wyrm",
    "tag": "NEW",
    "color": "orange",
    "children": [ /* header, paragraph, list, image, table, ... */ ]
  }
}
```

- `tag`: short label shown as a badge (default `SECTION`).
- `color`: `primary` | `gold` | `blue` | `green` | `purple` | `orange`. Used on the website and as the Discord embed colour.

### `patch_notes_section`

```json
{
  "type": "patch_notes_section",
  "data": {
    "children": [ /* blocks */ ]
  }
}
```

It has a fixed title. On the website this is a "Patch Notes" box with a wrench icon. On Discord it is `🔧 PATCH NOTES` in red (`#E74C3C`).

> **You don't need sections to keep a Discord post in order.** Sections are for grouping and colour. Order is kept for everything (see §10), and content outside sections is sent as embeds too.

---

## 7. Full Example Post

### 7.1 Creating it in PHP (tinker / seeder)

```php
use App\Models\Update;

$content = [
    'blocks' => [
        [
            'type' => 'osrs_header',
            'data' => [
                'header'    => 'The Ember Update',
                'subheader' => 'A new boss, a new skill cape, and lots of fixes',
                'color'     => 'gold',
            ],
        ],
        [
            'type' => 'paragraph',
            'data' => [
                'text' => "Welcome adventurers! This week brings one of our **biggest** updates yet.\n"
                        . "Read on for all the details.",
            ],
        ],
        [
            'type' => 'callout',
            'data' => [
                'type'    => 'new',
                'title'   => 'Double XP Weekend',
                'message' => 'Starts Friday at 18:00 server time.',
            ],
        ],

        // ── Section 1: custom_section ───────────────────────────────
        [
            'type' => 'custom_section',
            'data' => [
                'title' => 'New Boss: The Ember Wyrm',
                'tag'   => 'NEW',
                'color' => 'orange',
                'children' => [
                    [
                        'type' => 'paragraph',
                        'data' => [
                            'text' => "The **Ember Wyrm** lurks deep in the Volcanic Caverns.\n"
                                    . "## Drops\n"
                                    . "- Ember scale (`1/256`)\n"
                                    . "- Wyrm fang\n"
                                    . "  - Used to craft the *Ember blade*\n"
                                    . "- Pet: Baby wyrm",
                        ],
                    ],
                    [
                        'type' => 'image',
                        'data' => [
                            'url'     => '/assets/updates/ember_wyrm.png', // relative → url() makes it absolute for Discord
                            'caption' => 'The Ember Wyrm in its lair',
                        ],
                    ],
                    [
                        'type' => 'image',
                        'data' => [
                            'url'     => '/assets/updates/ember_drops.png',
                            'caption' => 'Unique drops',
                        ],
                    ],
                ],
            ],
        ],

        // ── Section 2: patch_notes_section ──────────────────────────
        [
            'type' => 'patch_notes_section',
            'data' => [
                'children' => [
                    [
                        'type' => 'header',
                        'data' => ['text' => 'Bug Fixes', 'level' => 3],
                    ],
                    [
                        'type' => 'list',
                        'data' => [
                            'style' => 'unordered',
                            'items' => [
                                'Fixed bank tabs resetting on logout',
                                'Fixed an issue where the GE showed wrong prices',
                            ],
                        ],
                    ],
                    [
                        'type' => 'paragraph',
                        'data' => [
                            'text' => "## Balance\n- Whip accuracy *slightly* reduced in PvP",
                        ],
                    ],
                ],
            ],
        ],

        [
            'type' => 'alert',
            'data' => [
                'type'    => 'warning',
                'message' => 'Servers restart at 12:00 for roughly 10 minutes.',
            ],
        ],
    ],
];

$update = Update::create([
    'title'          => 'The Ember Update',
    'content'        => json_encode($content),   // must be a JSON string
    'excerpt'        => 'A new boss, a new skill cape, and lots of fixes.',
    'category'       => 'Game Update',
    'author'         => 'Aragon Team',
    'client_update'  => true,
    'is_published'   => true,
    'is_featured'    => true,
    'is_pinned'      => false,
]);
// slug → "the-ember-update", published_at → now()
```

### 7.2 The same post as stored JSON (`updates.content`)

```json
{
  "blocks": [
    { "type": "osrs_header", "data": { "header": "The Ember Update", "subheader": "A new boss, a new skill cape, and lots of fixes", "color": "gold" } },
    { "type": "paragraph", "data": { "text": "Welcome adventurers! This week brings one of our **biggest** updates yet.\nRead on for all the details." } },
    { "type": "callout", "data": { "type": "new", "title": "Double XP Weekend", "message": "Starts Friday at 18:00 server time." } },
    {
      "type": "custom_section",
      "data": {
        "title": "New Boss: The Ember Wyrm",
        "tag": "NEW",
        "color": "orange",
        "children": [
          { "type": "paragraph", "data": { "text": "The **Ember Wyrm** lurks deep in the Volcanic Caverns.\n## Drops\n- Ember scale (`1/256`)\n- Wyrm fang\n  - Used to craft the *Ember blade*\n- Pet: Baby wyrm" } },
          { "type": "image", "data": { "url": "/assets/updates/ember_wyrm.png", "caption": "The Ember Wyrm in its lair" } },
          { "type": "image", "data": { "url": "/assets/updates/ember_drops.png", "caption": "Unique drops" } }
        ]
      }
    },
    {
      "type": "patch_notes_section",
      "data": {
        "children": [
          { "type": "header", "data": { "text": "Bug Fixes", "level": 3 } },
          { "type": "list", "data": { "style": "unordered", "items": ["Fixed bank tabs resetting on logout", "Fixed an issue where the GE showed wrong prices"] } },
          { "type": "paragraph", "data": { "text": "## Balance\n- Whip accuracy *slightly* reduced in PvP" } }
        ]
      }
    },
    { "type": "alert", "data": { "type": "warning", "message": "Servers restart at 12:00 for roughly 10 minutes." } }
  ]
}
```

### 7.3 Creating it through the admin form

The admin form posts the same fields. The `content` field is a hidden `<textarea id="contentJson">` that is filled on submit:

```js
document.getElementById('updateForm').addEventListener('submit', function () {
    const content = { blocks: rootEditor.serialize() };
    document.getElementById('contentJson').value = JSON.stringify(content, null, 2);
});
```

Checkbox fields (`client_update`, `is_published`, `is_featured`, `is_pinned`) are read with `$request->has(...)`. If a box is unchecked, the field is missing from the request and saved as `false`.

If the save fails validation (e.g. an empty title), the form comes back with **what you submitted**: the blocks (from the submitted `content`), the text fields and the checkboxes, plus the error.

### 7.4 Using the editor

Create and edit use the same editor, `resources/views/admin/updates/partials/form.blade.php`. Change it once and both pages change.

**Every block has a toolbar:**

| Control | What it does |
|---|---|
| <kbd>⋮⋮</kbd> grip (left) | Drag the block to a new place. **Only the grip starts a drag**, so you can select text in a field normally. A block inside a section moves only within that section, and dragging it never moves the section itself |
| ↑ / ↓ | Move the block one place up or down (disabled at the top and bottom of its list) |
| + | Opens a menu to **insert a new block right below** this one. Inside a section the menu has no sections. *Images (upload several)* inserts one image block per file |
| ⧉ | Duplicate the block (with everything in it) right below |
| ✕ | Remove the block. Removing a section that has content asks first |

The *Add …* buttons under the editor (and inside each section) still add at the end of that list.

**Images:**

- *Add Images (several)* (and *Images* in a section) opens a file picker that takes **several files at once**. One image block is added per file, in the order picked, and each is uploaded straight away.
- **Paste** an image (<kbd>Ctrl</kbd>+<kbd>V</kbd>, e.g. a screenshot) while a block is selected, and it is added right below that block, in the same section. If the selected block is an **empty** image block, the image goes into it instead. With nothing selected, it goes at the end.
- **Drop** image files from your computer onto the editor, or onto a section's content area. They are added where you drop them.
- Uploads go to `POST /admin/updates/upload-image` (≤ 5 MB each). A failed upload shows the reason.

Images in a row become one gallery on Discord (§10.3), so this is the quickest way to add a set of screenshots.

---

## 8. Rendering on the Website

```blade
{!! \App\Helpers\UpdateRenderer::render($update->content) !!}
```

- `render()` decodes the JSON and calls `renderBlock()` for each block. If the content is not valid block JSON, it is shown as escaped plain text with `nl2br`.
- Sections call `renderBlock()` again for each child.
- Other helpers:
  - `UpdateRenderer::extractPlainText($json, 200)`: plain-text summary.
  - `UpdateRenderer::renderPreview($json, 300)`: renders blocks until a "weight" budget runs out (used for previews/cards).

---

## 9. Public API

All routes are rate limited (`throttle:60,1`; `show` uses `throttle:30,1`).

| Method | Endpoint | Description |
|---|---|---|
| GET | `/api/updates/latest` | The 3 newest published updates that are **not hotfixes**, pinned first. Cached in memory for 30s (`api.updates.latest`) |
| GET | `/api/updates?per_page=10&category=…&featured=1` | Paginated list (max 50 per page), `Cache-Control: max-age=180` |
| GET | `/api/updates/{slug}` | Single update with raw `content` JSON. **Increments `views`**. `max-age=300` |

Example `latest` response:

```json
{
  "success": true,
  "updates": [
    {
      "id": 42,
      "title": "The Ember Update",
      "slug": "the-ember-update",
      "date": "2026-11-15T12:00:00+00:00",
      "excerpt": "A new boss, a new skill cape, and lots of fixes.",
      "featured_image": null,
      "category": "Game Update",
      "is_featured": true,
      "is_pinned": false
    }
  ]
}
```

---

## 10. Discord Webhook Sender

Entry point: `POST /admin/updates/{update}/send-to-discord` → `UpdateController@sendToDiscord`. It uses two classes:

- `App\Services\Updates\DiscordUpdateFormatter` turns the blocks into the **ordered list of messages** to send. It is pure PHP, so it can be unit tested: `vendor/bin/phpunit tests/Unit/DiscordUpdateFormatterTest.php`.
- `App\Services\Updates\DiscordWebhookSender` posts **one message at a time**.

### 10.1 Webhook lookup

```php
$webhooks = $this->discordWebhook->getActiveWebhooks('update.published');
```

`DiscordWebhookService::getActiveWebhooks()` caches the result for **300 seconds** under `webhooks.update.published`. `WebhookController` calls `clearCache()` after every create, update, delete or toggle. If no webhook is found, the admin gets redirected with an error.

### 10.2 How order is kept

Earlier versions posted every piece (header, each text run, each image, each section, footer) as its own webhook call, without Discord's `wait` option. Discord then answers right away, before the message is stored, so posts sent close together could appear **out of order**. Images in a row were the worst case.

Now:

1. **The whole update is built first**, as a list of embeds. The embeds are packed into as few messages as possible: up to **10 embeds and 6000 embed characters per message**. Inside one message, Discord always shows the embeds in order.
2. **Each message is sent with `?wait=true`.** Discord only answers once the message exists, and the next message is not sent until then.
3. **The send stops at the first failure** for a webhook. The admin message says how far it got, for example `after 1 of 3 message(s)`, and gives Discord's own error text.

A typical update is now **2 or 3 messages** instead of 10–40:

```
Message 1   content: 📢 **New Update: <title>**  (+ Category / Author)
            embeds:  first ≤10 embeds of the post
Message 2…  embeds:  the next embeds (only for long posts)
Last        content: 🔗 **Read full update:** <link>
```

Every message has `allowed_mentions: { parse: [] }`, so `@everyone`, `@here`, roles or users written in an update **never ping**.

### 10.3 Blocks → embeds

The formatter walks the top-level blocks in order:

| Block | What happens |
|---|---|
| `custom_section` | New embed titled `[TAG] Title` in the section's `color`. Its children are added to it |
| `patch_notes_section` | New red embed titled `🔧 PATCH NOTES` |
| `header` (top level) | New embed with the header text as its title (gold, `#D4A574`) |
| `osrs_header` (top level) | New embed titled with `header`, `*subheader*` as its first line |
| `separator` (top level) | Ends the current embed; the next content starts a new one |
| text blocks (`paragraph`, `list`, `code`, `alert`, `callout`, `quote`, `table`, …) | Added to the current embed's description, separated by a blank line. Outside sections they go into a gold embed |
| `image` | Shown at the **bottom** of the current embed. The caption goes in the embed footer |

Rules that keep the visual order right:

- **Text after an image starts a new embed** (untitled, same colour), so the text never moves above the image.
- **Images in a row form a gallery.** Up to 4 images are sent as embeds sharing the same `url` (the update link plus `?gallery=N`), which Discord shows as one image grid. Their captions are joined with ` · ` in the footer. A 5th image starts a new gallery, and a gallery is never split across two messages.
- **Long text** is split into several embeds at line breaks (each at most 4000 characters). A ```` ``` ```` code block cut in two is closed and reopened, so it never breaks.
- **Relative image paths** (`/assets/updates/x.png`) are made absolute with the site's `url('/')`. **`APP_URL` must be the public address**, or Discord cannot load the images.

### 10.4 Tables

Discord has no table markdown, so tables are turned into text. Rows come from `data.data`, which is what the editor saves; older content with `data.content` also works. The first row is the heading row.

- **Narrow tables** (the full row fits in **56 characters**) become an aligned monospace grid in a code block:

  ```
  Item         | Price
  -------------+------
  Abyssal whip | 2.5m
  Dragon claws | 40m
  ```

  Cells longer than 24 characters are shortened with `…`.

- **Wider tables** become a list with **one line per row**. The first column is the bold label, and the other cells are shown as `Heading: value`, with empty cells left out:

  ```
  • **Gorthak, The Ogre King** — Location: Orc Stronghold · Requirement: Warchief's Key · Unique drop: Omni Cape piece
  • **Arachnyx** — Location: Araxxi Lair · Requirement: Brood Key
  ```

  A code block wider than about 56 characters wraps inside the embed on desktop (and sooner on phones), which breaks the columns. The list stays readable everywhere.

### 10.5 Sending, retries and rate limits (`DiscordWebhookSender`)

```php
Http::timeout(20)->post($webhookUrl . '?wait=true', $payload);
```

| Discord answers | What the sender does |
|---|---|
| `200` + message | Done; the next message is sent |
| `429` (rate limited) | Waits `retry_after` from the reply (at most 60 s), then sends the same message again |
| `5xx` | Waits 2, 4, 8 s, then tries again (up to 4 attempts) |
| `4xx` (bad payload, deleted webhook…) | Stops at once; the admin sees Discord's error, e.g. `Invalid Form Body: {"embeds":…}` |
| no answer (connection error) | Tries again. A **timeout** is retried only once, since Discord may have stored the message and a second try could post it twice |

It also reads the `X-RateLimit-Remaining` and `X-RateLimit-Reset-After` headers, and waits before the next call when the webhook's allowance is used up. `sendToDiscord` raises PHP's time limit to 300 s for long posts.

### 10.6 Calling the sender from your own code

```php
use App\Services\Updates\DiscordUpdateFormatter;
use App\Services\Updates\DiscordWebhookSender;

$update = \App\Models\Update::where('slug', 'the-ember-update')->firstOrFail();
$messages = (new DiscordUpdateFormatter())->build(
    json_decode($update->content, true)['blocks'] ?? [],
    [
        'title' => $update->title,
        'category' => $update->category,
        'author' => $update->author,
        'url' => route('updates.show', $update->slug),
        'base_url' => url('/'),
    ]
);

// Inspect without sending:
dump($messages);

// Or send to one webhook:
$sender = app(DiscordWebhookSender::class);
foreach ($messages as $payload) {
    $sender->send('https://discord.com/api/webhooks/…', $payload); // returns the created message (with 'id')
}
```

For a one-off embed to every active webhook of an event, `DiscordWebhookService::sendNotification()` still exists (used by promotions). It does not use `?wait=true`.

### 10.7 Testing with a test webhook

The Discord button on each row of the updates list is a split button:

- **The Discord icon** sends to the **live** webhooks (every active `update.published` webhook), after a confirmation.
- **The arrow next to it** opens a menu:
  - *Send to live webhooks*: same as the icon.
  - *Send to test webhook…*: opens a modal where you paste one webhook URL. The update is sent exactly as the live button would send it, but **only to that URL**.

How the test send works (`UpdateController@sendToDiscordTest`):

- The URL must look like `https://discord.com/api/webhooks/<id>/<token>`. `discordapp.com`, `ptb.` / `canary.` and `/api/v10/` forms are also accepted. Anything else is rejected before Discord is called, and the modal reopens with the error.
- The URL is **not stored or logged on the server**. Ticking *Remember this webhook in this browser* keeps it in the browser's `localStorage` (`aragon.updates.testWebhook`), so the modal is pre-filled next time. Untick it to forget the URL.
- The result shows as the usual green/red banner, for example `Update sent to the test webhook (2 message(s)). The live webhooks were not used.`

A good setup is a private channel with its own webhook. Send every new update there first, check it, then use the live button.

Test sends are **not recorded** (§10.8), because they aren't the live post.

### 10.8 Preview, re-sending and editing a live post

**Preview.** *Preview Discord post* in the arrow menu (`GET /admin/updates/{update}/discord-preview`) opens a page that draws the messages roughly as Discord shows them: embed colours, titles, markdown, image galleries and message breaks. Nothing is sent from it. It also lists where the update is already posted, and gives the raw webhook JSON. It shows the **saved** version, so save the update first to preview changes.

**What is remembered.** Every live send stores the Discord message ids per webhook in `update_discord_posts` (Discord returns them because of `?wait=true`). The updates list then shows a Discord badge with the date of the last send; hovering it lists each webhook.

**Sending an update that is already posted.** The live button opens a dialog with three choices (`mode` in the request; `App\Services\Updates\UpdateDiscordPublisher`):

| Choice | `mode` | What happens on each webhook |
|---|---|---|
| **Update the existing post** (default) | `edit` | The recorded messages are **edited in place** (`PATCH …/messages/{id}`): same place in the channel, reactions kept, Discord marks them *(edited)*. Messages the new version no longer needs are deleted. If the new version needs **more** messages than the old post, or a message was deleted in Discord, it falls back to *Delete and re-post*, and the result banner says why |
| **Delete and re-post** | `repost` | The old messages are deleted, then the update is posted fresh at the bottom of the channel. Reactions are lost |
| **Post a new copy** | `new` | Posts again and leaves the old post alone. The old post is forgotten and can't be edited from the admin any more |

An update that was never posted is just posted (`new`), after the usual confirmation.

Things to know:

- A webhook can only edit or delete **its own** messages, and only while the webhook still exists with the same token. If the webhook is deleted or recreated in Discord, edits fail. *Delete and re-post* then posts the new version and reports that the old post couldn't be deleted.
- Posts sent before this feature (or with the test webhook) have no recorded ids. *Update the existing post* simply posts them, and the banner says so.
- If a send fails halfway, the messages that did go out are still recorded, so the next *Update* or *Re-post* cleans them up.
- Editing replaces each message completely: text and embeds that the new version doesn't have are cleared. Message 1 always keeps the header, and the last message the *Read full update* link, whose preview card Discord rebuilds after the edit.

---

## 11. Example: What Discord Receives

For the post in §7, every `update.published` webhook receives **2 messages**:

| Message | Content |
|---|---|
| 1 | Header `📢 **New Update: The Ember Update**` / `**Category:** Game Update` / `**Author:** Aragon Team`, then 4 embeds:<br>1. gold `The Ember Update`: `*A new boss, a new skill cape, and lots of fixes*`, the welcome paragraph, `✨ **Double XP Weekend**` + its message<br>2. orange `[NEW] New Boss: The Ember Wyrm`: the boss paragraph (with `## Drops` and the bullet list), then **both images as one gallery** (`ember_wyrm.png`, `ember_drops.png`), footer `The Ember Wyrm in its lair · Unique drops`<br>3. red `🔧 PATCH NOTES`: `### Bug Fixes`, the two fixes, `## Balance` and its bullet<br>4. gold, untitled: `⚠️ Servers restart at 12:00 for roughly 10 minutes.` |
| 2 | `🔗 **Read full update:** https://your-domain.com/updates/the-ember-update` |

The second gallery image counts as its own embed in the 10-per-message limit, so message 1 holds 5 embed objects in total.

---

## 12. Client Update Notification

`POST /admin/updates/{update}/notify-client-update`, with an optional `role_id` (Discord role ID, max 50 characters).

It sends one plain message to every `update.published` webhook:

```
🔔 **Client Update Available!**

Please make sure to download the new client or refresh your launcher to be able to see the latest content added to Aragon.

<@&123456789012345678>
```

Payload with a role:

```json
{
  "content": "🔔 **Client Update Available!**\n\n...\n\n<@&123456789012345678>",
  "allowed_mentions": { "parse": [], "roles": ["123456789012345678"] }
}
```

`allowed_mentions.parse = []` stops `@everyone`/`@here`/user pings in the text from firing. **Only** the given role is allowed to ping. Without `role_id`, nobody is pinged.

---

## 13. Admin Routes

All routes are under `/admin`, using the `auth` + `owner` middleware and named `admin.updates.*`.

| Method | URI | Action |
|---|---|---|
| GET | `/admin/updates` | List (search, `status=published|draft|featured|pinned`, `category`) + stats |
| GET | `/admin/updates/create` | Editor |
| POST | `/admin/updates` | `store` |
| POST | `/admin/updates/import` | `import`: create an update from pasted JSON (§15) |
| GET | `/admin/updates/{update}/edit` | Editor |
| PUT/PATCH | `/admin/updates/{update}` | `update` |
| DELETE | `/admin/updates/{update}` | `destroy` (cascades to its hotfixes) |
| PATCH | `/admin/updates/{update}/toggle-publish` | Sets `published_at` when first published |
| PATCH | `/admin/updates/{update}/toggle-featured` | |
| PATCH | `/admin/updates/{update}/toggle-pinned` | |
| POST | `/admin/updates/{update}/send-to-discord` | §10: send to every active `update.published` webhook; `mode` = `new` \| `edit` \| `repost` (§10.8) |
| GET | `/admin/updates/{update}/discord-preview` | §10.8: preview of the Discord messages, sends nothing |
| GET | `/admin/updates/{update}/export` | `export`: download the update as `<slug>.json` in the import format (§15.5) |
| POST | `/admin/updates/{update}/send-to-discord-test` | §10.7: send to one webhook URL typed in (`webhook_url`), for testing |
| POST | `/admin/updates/{update}/notify-client-update` | §12 |
| POST | `/admin/updates/upload-image` | `image` (jpeg/png/jpg/gif/webp, ≤ 5 MB) → saved to `public/assets/updates/`, returns `{ "success": true, "url": "/assets/updates/<file>" }` |

Public pages: `GET /updates` (list) and `GET /updates/{slug}` (`updates.show`, also used for the Discord footer link).

---

## 14. Limits, Gotchas and Known Issues

**Discord limits used by the code**

| Item | Discord limit | Code |
|---|---|---|
| Message `content` | 2000 chars | the header is cut at 2000 |
| Embeds per message | 10 | packed up to 10 |
| Embed characters per message (title + description + footer) | 6000 | packed up to 6000 |
| Embed `description` | 4096 chars | split at 4000 into more embeds |
| Embed `title` | 256 chars | cut with `…` |
| Images in one gallery | 4 | a 5th image starts a new gallery |

**Gotchas**

- **Sending is manual.** Publishing an update does not post it to Discord.
- **Re-sending asks first.** An update already posted to the live webhooks opens the *Already posted* dialog (§10.8), so a second copy is only posted when you pick *Post a new copy*.
- **Images must be reachable by Discord.** Relative paths use `APP_URL`; on `localhost` the images are blank in Discord.
- **No nested sections.** The editor blocks them, and the formatter skips a section found inside another section's `children`.
- **HTML is removed** from headers, list items, captions, table cells and `raw` blocks. Paragraph text is sent as written (Discord shows HTML tags as text).
- **Mentions never ping** in update posts (`allowed_mentions` is empty). The *Notify Client Update* message is the only one that can ping, and only the role you enter.
- **Webhook cache:** if you change the `webhooks` table directly in the database (not through the admin UI), call `app(DiscordWebhookService::class)->clearCache()` or wait 5 minutes.

---

## 15. Importing and Exporting an Update as JSON

The **Updates** page in the admin panel has an **Import Update** button. It opens a modal where you paste (or load from a `.json` file) a complete update, and it is saved as a new update in one step.

### 15.1 How it works

```
Admin → Updates → "Import Update"
   │  paste JSON / "Load .json file" / "Insert example" / "Format"
   │  (in-browser check: valid JSON, has a title, has a non-empty blocks array)
   ▼
POST /admin/updates/import   (field: import_json)
   │  UpdateController@import
   │   1. json_decode: must be a JSON object
   │   2. validate the metadata (same rules as the normal form)
   │   3. find blocks: root "blocks", or "content": { "blocks": [...] } (object or JSON string)
   │   4. validate every block recursively (validateImportBlocks)
   │   5. Update::create(...): slug is generated automatically
   ▼
Redirect to /admin/updates (the list) with a success message
```

- **Imports are saved as drafts** unless the JSON says `"is_published": true`. This lets you review the post in the editor before it goes live. When it is published, `published_at` is set to now (unless you gave one).
- If something is wrong, the modal **opens again with your JSON still in it** and an error that points to the exact block, for example `blocks[2].data.children[0]: sections cannot be nested inside other sections.`
- Importing **does not send anything to Discord**. Use the Discord button on the list as usual.
- The JSON shape is the same as `updates.content`. To copy an existing update, take its `content` from `GET /api/updates/{slug}`, wrap it as `{ "title": "...", "content": <that content> }` and import it.

### 15.2 Import JSON format

| Key | Required | Type | Default |
|---|---|---|---|
| `title` | **yes** | string (max 255) | — |
| `blocks` | **yes**¹ | array of blocks (§4) | — |
| `content` | alternative¹ | `{ "blocks": [...] }` (object or JSON string) | — |
| `excerpt` | no | string (max 500) | `null` (generated from the first paragraph) |
| `category` | no | string (max 100) | `null` |
| `author` | no | string (max 100) | `null` |
| `featured_image` | no | string (max 500) | `null` |
| `meta_description` | no | string (max 160) | `null` |
| `client_update` | no | boolean | `false` |
| `is_published` | no | boolean | **`false` (draft)** |
| `is_featured` | no | boolean | `false` |
| `is_pinned` | no | boolean | `false` |
| `published_at` | no | date string, e.g. `"2026-11-20 18:00:00"` | now, if published |

¹ Provide either `blocks` or `content.blocks`.

Block rules checked on import:
- Every block must be an object with a `type` from the list in §4. Unknown types are rejected.
- `data`, if present, must be an object.
- `custom_section` / `patch_notes_section` are allowed **only at the top level**. Their `data.children` must be an array of non-section blocks.
- The fields inside `data` are **not** checked further. A missing field just renders empty, the same as in the editor.

### 15.3 Example: sections only, using paragraph formatting + images

This post uses **only `custom_section` blocks**. Every section holds **only `paragraph` and `image` children**, and all headings, lists and emphasis are written with paragraph formatting (§5). There are no blocks outside the sections and no `header`/`list` components. Paste it into the Import modal as is:

```json
{
  "title": "Winter Wonderland Update",
  "category": "Game Update",
  "author": "Aragon Team",
  "excerpt": "The Winter event is here, plus a new raid tier and quality-of-life changes.",
  "client_update": true,
  "is_published": false,
  "is_featured": true,
  "blocks": [
    {
      "type": "custom_section",
      "data": {
        "title": "Winter Wonderland Event",
        "tag": "EVENT",
        "color": "blue",
        "children": [
          {
            "type": "paragraph",
            "data": {
              "text": "Snow has fallen across the land and the **Winter Wonderland** event is now live!\n## How to take part\n- Talk to the **Snow Queen** at the Edgeville square\n- Collect *snowflakes* from any skilling activity\n  - Higher level activities drop more snowflakes\n  - Snowflakes are `untradeable`\n- Trade snowflakes in for exclusive cosmetics\n## Duration\n- Runs until **January 5th** at 23:59 server time"
            }
          },
          {
            "type": "image",
            "data": {
              "url": "/assets/updates/winter_square.png",
              "caption": "Edgeville covered in snow"
            }
          },
          {
            "type": "image",
            "data": {
              "url": "/assets/updates/winter_rewards.png",
              "caption": "Event reward cosmetics"
            }
          }
        ]
      }
    },
    {
      "type": "custom_section",
      "data": {
        "title": "Frozen Citadel: Hard Mode",
        "tag": "NEW",
        "color": "purple",
        "children": [
          {
            "type": "paragraph",
            "data": {
              "text": "The Frozen Citadel raid now has a **Hard Mode** for experienced teams.\n## Changes in Hard Mode\n- All bosses have `+25%` health and new mechanics\n- Team size of **3 to 5** players\n- Unique reward: the *Glacial crown*\n### Requirements\n- Completed the normal mode at least **10 times**\n- 90+ in all combat skills"
            }
          },
          {
            "type": "image",
            "data": {
              "url": "/assets/updates/citadel_hard.png",
              "caption": "The Frozen Citadel's final boss"
            }
          }
        ]
      }
    },
    {
      "type": "custom_section",
      "data": {
        "title": "Quality of Life",
        "tag": "QOL",
        "color": "green",
        "children": [
          {
            "type": "paragraph",
            "data": {
              "text": "## General\n- Bank **search** now remembers your last query\n- Added a `::drops` command to view your recent drops\n## Fixes\n- Fixed the GE showing *outdated* prices after a restart\n- Fixed run energy not restoring while banking\nThanks to everyone who reported these in the **#bug-reports** channel!"
            }
          }
        ]
      }
    }
  ]
}
```

**On the website**, this renders as three colored section boxes (blue, purple, green), each with its tag badge, headings, nested bullet lists and images.

**On Discord** (after you press *Send to Discord*), each webhook receives:

| Message | Content |
|---|---|
| 1 | header text (`📢 **New Update: Winter Wonderland Update**` + category + author), then 4 embeds:<br>• blue `[EVENT] Winter Wonderland Event`: the paragraph, then **both images as one gallery**, captions `Edgeville covered in snow · Event reward cosmetics` in the footer<br>• purple `[NEW] Frozen Citadel: Hard Mode` + `citadel_hard.png`<br>• green `[QOL] Quality of Life` (text only) |
| 2 | `🔗 **Read full update:** …/updates/winter-wonderland-update` |

The whole post is **2 messages**.

### 15.4 Minimal import

```json
{
  "title": "Server Maintenance",
  "is_published": true,
  "blocks": [
    {
      "type": "custom_section",
      "data": {
        "title": "Scheduled Downtime",
        "tag": "INFO",
        "color": "gold",
        "children": [
          { "type": "paragraph", "data": { "text": "Servers restart at **12:00** server time.\n- Expected downtime: `10 minutes`\n- Log out *before* the restart to be safe" } }
        ]
      }
    }
  ]
}
```

### 15.5 Exporting an update

Any update can be downloaded as a `.json` file in exactly the import format, to back it up, copy it to another site, or edit it by hand and import it again:

- **Updates list:** arrow menu next to the Discord button → **Export as JSON**.
- **Edit page:** **Export JSON** button at the bottom of the form (exports the **saved** version, so save first).

Route: `GET /admin/updates/{update}/export` (`UpdateController::export`), file name `<slug>.json`. The file holds `title`, `excerpt`, `category`, `author`, `featured_image`, `meta_description`, `client_update`, `is_published`, `is_featured`, `is_pinned` and `blocks` (the update's content blocks, unchanged).

On purpose, an export always says `"is_published": false` and leaves out `published_at`, `slug` and the hotfix link, so importing it creates an undated **draft** copy instead of a second live post. Set `is_published` to `true` in the file if you want the copy live straight away. Images are kept as the URLs stored in the blocks (nothing is re-uploaded).

An update with no content blocks exports fine, but the importer refuses it (it needs at least one block).
