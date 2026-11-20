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
15. [Importing an Update from JSON](#15-importing-an-update-from-json)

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
| `app/Http/Controllers/Admin/UpdateController.php` | Admin CRUD, toggles, image upload, **Discord sender** |
| `app/Helpers/UpdateRenderer.php` | Block JSON → HTML (website) |
| `app/Http/Controllers/Api/UpdateApiController.php` | Public JSON API |
| `app/Services/DiscordWebhookService.php` | Looks up active webhooks (cached), sends promotion embeds, clears the cache |
| `app/Models/Webhook.php` | Webhook model (`name`, `url`, `event_type`, `is_active`) |
| `app/Http/Controllers/Admin/WebhookController.php` | Admin CRUD for webhooks (clears the cache on every change) |
| `resources/views/admin/updates/create.blade.php` / `edit.blade.php` | `BlockEditor` JS (nested editors for sections) |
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
| `header` | `text`, `level` (2–4) | `<h2>`–`<h4>` | `## **text**` (level capped at 3) |
| `paragraph` | `text` (supports the mini-markdown in §5) | rich text | markdown text |
| `list` | `items[]`, `style` (`ordered`/`unordered`) | `<ul>`/`<ol>` | `1.` / `•` lines |
| `code` | `code` | `<pre>` | ```` ``` ```` block |
| `image` | `url` (or `file.url`), `caption` | `<img>` | posted on its own (image URL), or inside a section embed |
| `alert` | `type` (`info`/`warning`/`success`/`danger`), `message` | colored box | `⚠️ **Alert:** message` |
| `callout` | `type` (`info`/`tip`/`warning`/`important`/`new`), `title`, `message` | colored box | `💡 **title**\nmessage` |
| `table` | `data` (array of rows, first row = header) | `<table>` | see [Known Issues](#14-limits-gotchas-and-known-issues) |
| `separator` | — | `<hr>` | skipped |
| `osrs_header` | `header`, `subheader`, `color` | styled banner | `**>>> header**\n*subheader*` |
| `patch_notes_section` | `children[]` | red "Patch Notes" box | **red embed** |
| `custom_section` | `title`, `tag`, `color`, `children[]` | colored box with tag badge | **blue embed** |
| `quote`, `delimiter`, `raw` | — | rendered as a paragraph | `>` quote / `✦ ✦ ✦` / raw text |

---

## 5. Paragraph Formatting Syntax

`paragraph.data.text` is plain text with a small markdown dialect. Both `UpdateRenderer::formatRichText()` (web) and `UpdateController::formatParagraphForDiscord()` (Discord) parse it **line by line** (`\n`):

| Syntax | Website | Discord |
|---|---|---|
| `# Heading` / `## Heading` / `### Heading` | `<h2>` / `<h3>` / `<h4>` (one level down) | `# **Heading**` / `## **…**` / `### **…**` |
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

Sections are **container blocks**. Their `data.children` array holds normal blocks. The admin editor creates a nested `BlockEditor` for each section (`initializeNestedEditor`). Nested editors run with `allowSections = false`, so **sections cannot be nested inside sections**.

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
- `color`: `primary` | `gold` | `blue` | `green` | `purple` | `orange`. **Only used on the website.** Discord always uses blue (`5814783`).

### `patch_notes_section`

```json
{
  "type": "patch_notes_section",
  "data": {
    "children": [ /* blocks */ ]
  }
}
```

It has a fixed title. On the website this is a "Patch Notes" box with a wrench icon. On Discord it is `🔧 PATCH NOTES` in red (`15158332`).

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

Entry point: `POST /admin/updates/{update}/send-to-discord` → `UpdateController@sendToDiscord`.

### 10.1 Webhook lookup

```php
$webhooks = $this->discordWebhook->getActiveWebhooks('update.published');
```

`DiscordWebhookService::getActiveWebhooks()` caches the result for **300 seconds** under `webhooks.update.published`. `WebhookController` calls `clearCache()` after every create, update, delete or toggle, so changes in the admin show up right away. If no webhook is found, the admin gets redirected with an error.

### 10.2 Message order (per webhook)

Every webhook gets this **ordered sequence of separate POSTs**:

```
1. HEADER   (plain content)   📢 **New Update: <title>**
                              **Category:** <category>   (if set)
                              **Author:** <author>       (if set)

2. BODY     (sendContentBlocksToDiscord) walks the top-level blocks in order:
              ├─ text-like block      → appended to a text buffer
              ├─ image                → flush buffer, then post the image URL (+ *caption*)
              ├─ table                → flush buffer, then post a 📊 code-block table
              └─ custom_section /
                 patch_notes_section  → flush buffer, then post an EMBED (see 10.4)
            any text left in the buffer at the end is posted

3. FOOTER   (plain content)   🔗 **Read full update:** https://…/updates/<slug>
```

If any step fails after its retries, the remaining steps for **that webhook** stop (an exception is thrown). For example, the footer is not sent if the body failed, so messages never arrive out of order. Other webhooks still get their messages. The admin sees `Update sent to N Discord webhook(s) successfully!`, plus any per-webhook errors.

### 10.3 Text buffering and splitting

Text-like blocks (`header`, `paragraph`, `list`, `code`, `alert`, `callout`, `osrs_header`, `quote`, `delimiter`, `raw`) are converted by `convertBlockToDiscord()` and joined with `\n\n` into one buffer. This sends as few messages as possible.

When the buffer is flushed, `splitDiscordMessage($text, 1900)` breaks it into chunks of **1900 characters or less** (Discord's limit is 2000) at **line boundaries**. A single line longer than 1900 characters is cut hard.

### 10.4 Section → Embed conversion (`sendSectionAsEmbed`)

| Embed field | `custom_section` | `patch_notes_section` |
|---|---|---|
| `title` | `"[TAG] Title"` (or just `Title` if there is no tag) | `"🔧 PATCH NOTES"` |
| `color` | `5814783` (#58B9FF blue) | `15158332` (#E74C3C red) |
| `description` | text from all non-image children, joined with `\n\n` | same |
| `image` | **first** image child | same |
| `footer.text` | caption of the first image (HTML stripped) | same |

Rules:
- Children are converted with the same `convertBlockToDiscord()` used for top-level text, so paragraph markdown (§5) works inside embeds.
- The description is cut to **4000 characters** plus `...` (Discord's limit is 4096). An empty section shows `No content`.
- Relative image URLs (`/assets/updates/x.png`) become absolute with Laravel's `url()`. **`APP_URL` must be a public address**, or Discord cannot load the images.
- **Each extra image** is sent as its own embed after the main one. It uses the same color, has no title, and shows the caption as an italic `description`.

Payload sent for the custom section from §7:

```json
{
  "embeds": [
    {
      "title": "[NEW] New Boss: The Ember Wyrm",
      "description": "The **Ember Wyrm** lurks deep in the Volcanic Caverns.\n\n## **Drops**\n\n• Ember scale (`1/256`)\n• Wyrm fang\n  • Used to craft the *Ember blade*\n• Pet: Baby wyrm",
      "color": 5814783,
      "image": { "url": "https://your-domain.com/assets/updates/ember_wyrm.png" },
      "footer": { "text": "The Ember Wyrm in its lair" }
    }
  ]
}
```

…followed by:

```json
{
  "embeds": [
    {
      "color": 5814783,
      "image": { "url": "https://your-domain.com/assets/updates/ember_drops.png" },
      "description": "*Unique drops*"
    }
  ]
}
```

### 10.5 Retry and rate limiting (`sendDiscordMessageWithRetry`)

```php
Http::timeout(10)->post($webhookUrl, $payload);
```

- Up to **3 attempts** per message.
- **Success (2xx):** sleep **350 ms**, then continue. This keeps a long post under Discord's per-webhook rate limit (about 5 requests per 2 seconds).
- **429 Too Many Requests:** wait `Retry-After` seconds (default 1s, **max 5s**), then retry.
- **Other errors or exceptions:** wait 500 ms, then retry.
- Returns `false` after 3 failed attempts, which stops that webhook's sequence (§10.2).

> The request is **synchronous**. A long post with many sections and images can take several seconds, because of the 350 ms pause per message. Keep this in mind for PHP `max_execution_time`.

### 10.6 Calling the sender from your own code

The block-conversion helpers are `private` to `UpdateController`. To send an update outside the admin UI (from a command or job, for example), call the controller action through the container:

```php
$controller = app(\App\Http\Controllers\Admin\UpdateController::class);
$controller->sendToDiscord(\App\Models\Update::where('slug', 'the-ember-update')->firstOrFail());
```

For a standalone embed, use `DiscordWebhookService::sendNotification()`. It sends one payload to every active webhook for an event, with 2 attempts:

```php
app(\App\Services\DiscordWebhookService::class)->sendNotification('update.published', [
    'content' => '📢 Quick announcement',
    'embeds'  => [[
        'title'       => '[INFO] Server Maintenance',
        'description' => "Servers restart at **12:00**.\n• Expected downtime: `10 min`",
        'color'       => 5814783,
        'footer'      => ['text' => 'Aragon Team'],
        'timestamp'   => now()->toIso8601String(),
    ]],
]);
```

---

## 11. Example: What Discord Receives

For the post in §7, every `update.published` webhook receives **7 messages** in this order:

| # | Kind | Content |
|---|---|---|
| 1 | text | `📢 **New Update: The Ember Update**`<br>`**Category:** Game Update`<br>`**Author:** Aragon Team` |
| 2 | text | buffered `osrs_header` + `paragraph` + `callout`:<br>`**>>> The Ember Update**`<br>`*A new boss, a new skill cape, and lots of fixes*`<br><br>`Welcome adventurers! This week brings one of our **biggest** updates yet.`<br><br>`Read on for all the details.`<br><br>`✨ **Double XP Weekend**`<br>`Starts Friday at 18:00 server time.` |
| 3 | embed (blue) | `[NEW] New Boss: The Ember Wyrm` + description + `ember_wyrm.png` + footer caption |
| 4 | embed (blue) | `ember_drops.png` + `*Unique drops*` |
| 5 | embed (red) | `🔧 PATCH NOTES`<br>`### **Bug Fixes**`<br>`• Fixed bank tabs resetting on logout`<br>`• Fixed an issue where the GE showed wrong prices`<br>`## **Balance**`<br>`• Whip accuracy *slightly* reduced in PvP` |
| 6 | text | `⚠️ **Alert:** Servers restart at 12:00 for roughly 10 minutes.` (the remaining buffer) |
| 7 | text | `🔗 **Read full update:** https://your-domain.com/updates/the-ember-update` |

(Messages 2 and 6 are the text buffer flushing before and after the sections. A buffer over 1900 characters would split into more messages.)

> Note that `formatParagraphForDiscord` joins separate lines with a **blank line** (`\n\n`) between them, while list items stay together. This is why "Welcome…" and "Read on…" appear as separate paragraphs in Discord.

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
| POST | `/admin/updates/{update}/send-to-discord` | §10 |
| POST | `/admin/updates/{update}/notify-client-update` | §12 |
| POST | `/admin/updates/upload-image` | `image` (jpeg/png/jpg/gif/webp, ≤ 5 MB) → saved to `public/assets/updates/`, returns `{ "success": true, "url": "/assets/updates/<file>" }` |

Public pages: `GET /updates` (list) and `GET /updates/{slug}` (`updates.show`, also used for the Discord footer link).

---

## 14. Limits, Gotchas and Known Issues

**Discord limits used by the code**

| Item | Discord limit | Code |
|---|---|---|
| Message `content` | 2000 chars | split at 1900 |
| Embed `description` | 4096 chars | cut at 4000 + `...` |
| Table inside an embed | — | only added if `description + table < 4000` |

**Gotchas**

- **Sending is manual.** Publishing an update does not post it to Discord.
- **Sending twice posts twice.** Nothing tracks whether an update was already sent.
- **Section `color` does not affect Discord.** `custom_section` is always blue and `patch_notes_section` is always red.
- **No nested sections.** The editor blocks them, and sections inside `children` are not handled by the Discord converter.
- **`separator` is dropped** in Discord.
- **HTML in captions** is removed with `strip_tags`. HTML in paragraph text is **not** removed for Discord (but is escaped on the website).
- **Webhook cache:** if you change the `webhooks` table directly in the database (not through the admin UI), call `app(DiscordWebhookService::class)->clearCache()` or wait 5 minutes.

**Known issue: tables are not sent to Discord**

The editor and `UpdateRenderer::renderTable()` store and read table rows in **`data.data`**:

```json
{ "type": "table", "data": { "data": [["Item", "Price"], ["Whip", "2.5m"]] } }
```

But `formatTableForDiscord()` / `formatTableForEmbed()` read **`data.content`** and **`data.withHeadings`**. Tables made in the admin editor therefore come out empty and are **skipped in Discord** without any error. To fix this, read `$data['data'] ?? $data['content'] ?? []` in both formatters and treat the first row as the heading row (as the website does).

---

## 15. Importing an Update from JSON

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

| # | Kind | Content |
|---|---|---|
| 1 | text | `📢 **New Update: Winter Wonderland Update**` + category + author |
| 2 | embed (blue) | `[EVENT] Winter Wonderland Event`: the paragraph as description, `winter_square.png` as image, caption in the footer |
| 3 | embed (blue) | `winter_rewards.png` with `*Event reward cosmetics*` |
| 4 | embed (blue) | `[NEW] Frozen Citadel: Hard Mode` + `citadel_hard.png` |
| 5 | embed (blue) | `[QOL] Quality of Life` (text only) |
| 6 | text | `🔗 **Read full update:** …/updates/winter-wonderland-update` |

There are no loose text messages between the embeds, because nothing sits outside a section. This is why the sections-only layout gives the cleanest Discord post. (Remember that Discord embeds are always blue for `custom_section`, whatever `color` you set; see §14.)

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
