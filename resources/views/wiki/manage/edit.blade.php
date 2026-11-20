@extends('wiki.manage.layout')

{{-- Create or edit a page. $page (new or existing), $baseRevisionId, $subject (WikiNpc/WikiItem or null), $categories --}}

@php
    $isNew = !$page->exists;
    $typeLabel = ['article' => 'Article', 'npc' => 'NPC page', 'item' => 'Item page'][$page->type];
@endphp

@section('manage-title', $isNew ? 'New ' . strtolower($typeLabel) : 'Edit: ' . $page->title)
@section('manage-crumb', $isNew ? 'New page' : $page->title)

@section('manage')
<form method="POST" action="{{ $isNew ? route('wiki.manage.pages.store') : route('wiki.manage.pages.update', $page) }}" class="wk-editor-form" id="wkEditorForm">
    @csrf
    @unless ($isNew) @method('PUT') @endunless
    @if ($isNew)
        <input type="hidden" name="type" value="{{ $page->type }}">
        <input type="hidden" name="subject_id" value="{{ $page->subject_id }}">
    @else
        <input type="hidden" name="base_revision_id" value="{{ old('base_revision_id', $baseRevisionId) }}">
    @endif

    @if ($page->type !== 'article')
        <div class="wk-note">
            <i class="fas fa-link" aria-hidden="true"></i>
            <span>
                Linked to {{ $page->type === 'npc' ? 'NPC' : 'item' }} <b>{{ $page->subject_id }}</b>@if ($subject) ({{ $subject->name }})@else, which is not in the published game data @endif.
                The page shows its infobox and {{ $page->type === 'npc' ? 'drop table' : 'stats and drop sources' }} automatically; place
                <code>{{ '{{' }}infobox {{ $page->type }}={{ $page->subject_id }}}}</code> or
                <code>{{ '{{' }}{{ $page->type === 'npc' ? 'drops' : 'stats' }} {{ $page->type }}={{ $page->subject_id }}}}</code> in the text to put them somewhere else.
            </span>
        </div>
    @endif

    <div class="wk-form-grid">
        <label class="wk-field wk-field-wide">
            <span>Title</span>
            <input type="text" name="title" value="{{ old('title', $page->title) }}" maxlength="150" required class="wk-input" id="wkTitle">
        </label>
        @if ($page->type !== 'article')
            <label class="wk-check">
                <input type="hidden" name="title_from_data" value="0">
                <input type="checkbox" name="title_from_data" value="1" @checked(old('title_from_data', $page->title_from_data))>
                <span>Use the game's name as the title (follows renames)</span>
            </label>
        @endif
        <label class="wk-field">
            <span>Address</span>
            <span class="wk-input-prefix"><span>/wiki/</span><input type="text" name="slug" value="{{ old('slug', $page->slug) }}" maxlength="150" pattern="[a-z0-9]+(-[a-z0-9]+)*" placeholder="made from the title" class="wk-input" id="wkSlug"></span>
            @unless ($isNew) <small>Changing it keeps the old address working (it redirects).</small> @endunless
        </label>
        <label class="wk-field">
            <span>Category</span>
            <select name="category_id" class="wk-input">
                <option value="">None</option>
                @foreach ($categories as $c)
                    <option value="{{ $c->id }}" @selected((string) old('category_id', $page->category_id) === (string) $c->id)>{{ $c->name }}</option>
                @endforeach
            </select>
            @if ($categories->isEmpty()) <small><a href="{{ route('wiki.manage.categories.index') }}">Add categories</a> to group pages.</small> @endif
        </label>
        <label class="wk-field wk-field-wide">
            <span>Summary <small>(one line, shown in search and lists)</small></span>
            <input type="text" name="summary" value="{{ old('summary', $page->summary) }}" maxlength="255" class="wk-input">
        </label>
    </div>

    <div class="wk-editor">
        <div class="wk-editor-pane">
            <div class="wk-toolbar" role="toolbar" aria-label="Formatting">
                <button type="button" data-wrap="## |" title="Heading"><i class="fas fa-heading"></i></button>
                <button type="button" data-wrap="**|**" title="Bold"><i class="fas fa-bold"></i></button>
                <button type="button" data-wrap="*|*" title="Italic"><i class="fas fa-italic"></i></button>
                <button type="button" data-wrap="- |" title="List"><i class="fas fa-list-ul"></i></button>
                <button type="button" data-wrap="> [!tip] |" title="Note"><i class="fas fa-lightbulb"></i></button>
                <button type="button" data-insert="| Column | Column |&#10;|---|---|&#10;| Text | Text |" title="Table"><i class="fas fa-table"></i></button>
                <span class="wk-toolbar-sep"></span>
                <button type="button" data-picker="link" title="Link to a page, monster or item"><i class="fas fa-link"></i> Link</button>
                <button type="button" data-picker="block" title="Insert a game data block"><i class="fas fa-cube"></i> Data block</button>
                <button type="button" data-upload title="Upload an image"><i class="fas fa-image"></i> Image</button>
                <input type="file" accept="image/png,image/jpeg,image/gif,image/webp" hidden id="wkUpload">
                <span class="wk-toolbar-sep"></span>
                <button type="button" data-help title="Formatting help"><i class="fas fa-circle-question"></i></button>
            </div>
            <textarea name="content" id="wkContent" class="wk-input wk-textarea" rows="24" required spellcheck="true">{{ old('content', $page->content) }}</textarea>
        </div>
        <div class="wk-editor-pane wk-preview-pane">
            <div class="wk-preview-head">Preview <span id="wkPreviewState"></span></div>
            <div class="wk-prose wk-preview" id="wkPreview" aria-live="polite"></div>
        </div>
    </div>

    <div class="wk-help" id="wkHelp" hidden>
        <table class="wk-table wk-table-text">
            <tbody>
                <tr><td><code>## Heading</code> <code>### Smaller</code></td><td>Headings (3 or more make a table of contents)</td></tr>
                <tr><td><code>**bold**</code> <code>*italic*</code> <code>`code`</code></td><td>Text styles</td></tr>
                <tr><td><code>- item</code> <code>1. item</code></td><td>Lists (indent 2 spaces to nest)</td></tr>
                <tr><td><code>[[Page title]]</code> <code>[[Page title|text]]</code></td><td>Link to a wiki page; red when it doesn't exist yet</td></tr>
                <tr><td><code>[[npc:3224]]</code> <code>[[item:16629|text]]</code></td><td>Link to a monster or item by game id</td></tr>
                <tr><td><code>[text](https://...)</code></td><td>Link to another website</td></tr>
                <tr><td><code>{{ '{{' }}drops npc=3224}}</code></td><td>Data block on its own line: <code>infobox npc=</code>/<code>item=</code>, <code>drops npc=</code>, <code>stats item=</code>, <code>droppedby item=</code></td></tr>
                <tr><td><code>{{ '{{' }}list name=pets}}</code></td><td>A list from the game data (first 50 rows): <code>name=</code> {{ implode(', ', array_keys(\App\Services\Wiki\WikiLists::LISTS)) }}, or <code>slot=ring</code>, <code>slot=weapon</code>... (<a href="{{ route('wiki.lists') }}" target="_blank" rel="noopener">all lists</a>)</td></tr>
                <tr><td><code>&gt; [!tip] text</code></td><td>Note box (<code>[!warning]</code> for a warning)</td></tr>
                <tr><td><code>| a | b |</code></td><td>Table; a <code>|---|---|</code> line under the first row makes it the header</td></tr>
                <tr><td><code>![caption](url)</code></td><td>Image (use the Image button to upload); image lines with no blank line between them show side by side</td></tr>
                <tr><td><code>\*</code> <code>\[</code> <code>\{</code> <code>\|</code></td><td>A backslash before a symbol shows it as text instead of formatting; <code>***text***</code> is bold italic</td></tr>
            </tbody>
        </table>
    </div>

    <div class="wk-form-grid wk-form-foot">
        <fieldset class="wk-field">
            <span>Status</span>
            <span class="wk-radios">
                <label><input type="radio" name="status" value="draft" @checked(old('status', $page->status) === 'draft')> Draft <small>(editors only)</small></label>
                <label><input type="radio" name="status" value="published" @checked(old('status', $page->status) === 'published')> Published</label>
            </span>
        </fieldset>
        <label class="wk-field wk-field-wide">
            <span>What did you change? <small>(optional, shown in the history)</small></span>
            <input type="text" name="note" value="{{ old('note') }}" maxlength="255" class="wk-input" placeholder="e.g. Added the strategy section">
        </label>
    </div>

    <div class="wk-form-actions">
        <button type="submit" class="wk-btn"><i class="fas fa-floppy-disk" aria-hidden="true"></i> {{ $isNew ? 'Create page' : 'Save' }}</button>
        <a href="{{ $isNew ? route('wiki.manage.index') : $page->url() }}" class="wk-btn wk-btn-ghost">Cancel</a>
        @unless ($isNew)
            <a href="{{ route('wiki.manage.pages.history', $page) }}" class="wk-btn wk-btn-ghost"><i class="fas fa-clock-rotate-left" aria-hidden="true"></i> History</a>
        @endunless
    </div>
</form>

@if (!$isNew && auth()->user()->isOwner())
    <form method="POST" action="{{ route('wiki.manage.pages.destroy', $page) }}" class="wk-danger-zone" onsubmit="return confirm('Delete this page? Owners only; its history is kept in the database.')">
        @csrf
        @method('DELETE')
        <button type="submit" class="wk-btn wk-btn-danger wk-btn-sm"><i class="fas fa-trash" aria-hidden="true"></i> Delete page</button>
        <small>Owners only.</small>
    </form>
@endif

<dialog class="wk-dialog" id="wkPicker">
    <form method="dialog" class="wk-dialog-inner">
        <h3 id="wkPickerTitle">Insert</h3>
        <div class="wk-picker-blocktypes" id="wkBlockTypes">
            <label><input type="radio" name="wkBlockType" value="drops" checked> Drops (NPC)</label>
            <label><input type="radio" name="wkBlockType" value="infobox"> Infobox (NPC or item)</label>
            <label><input type="radio" name="wkBlockType" value="stats"> Stats (item)</label>
            <label><input type="radio" name="wkBlockType" value="droppedby"> Dropped by (item)</label>
            <label><input type="radio" name="wkBlockType" value="loot"> Loot (box or chest key)</label>
        </div>
        <input type="search" class="wk-input" id="wkPickerSearch" placeholder="Search by name or id" autocomplete="off">
        <div class="wk-picker-results" id="wkPickerResults"></div>
        <div class="wk-form-actions"><button class="wk-btn wk-btn-ghost wk-btn-sm" value="cancel">Close</button></div>
    </form>
</dialog>
@endsection

@push('scripts')
    <script>
        window.WikiEditor = {
            previewUrl: @json(route('wiki.manage.preview')),
            lookupUrl: @json(route('wiki.manage.lookup')),
            uploadUrl: @json(route('wiki.manage.upload')),
            resolveUrl: @json(route('wiki.manage.resolve')),
            csrf: @json(csrf_token()),
            assetBase: @json(asset('')),
            wikiBase: @json(url('/wiki')),
            lists: @json(collect(\App\Services\Wiki\WikiLists::LISTS)->map(fn ($l) => $l[0])),
            slots: @json(\App\Models\WikiItem::SLOTS),
            visualEditor: true,
        };
    </script>
    <script src="{{ asset('assets/wiki/editor.js') }}?v={{ @filemtime(public_path('assets/wiki/editor.js')) }}"></script>
    <script src="{{ asset('assets/wiki/visual-editor.js') }}?v={{ @filemtime(public_path('assets/wiki/visual-editor.js')) }}"></script>
    <script src="{{ asset('assets/wiki/drop-odds.js') }}?v={{ @filemtime(public_path('assets/wiki/drop-odds.js')) }}"></script>
@endpush
