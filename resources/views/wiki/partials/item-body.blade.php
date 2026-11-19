{{-- Item page body (both designs). Default layout of an item page: infobox, stats and dropped-by. --}}
@if (auth()->user()?->canEditWiki())
    <div class="wk-pagebar">
        <span class="wk-pagebar-note">No page has been written about {{ $item->name }} yet; this is its game data.</span>
        <span class="wk-pagebar-actions">
            <a href="{{ route('wiki.manage.pages.create', ['type' => 'item', 'subject' => $item->item_id]) }}" class="wk-btn wk-btn-sm"><i class="fas fa-pen" aria-hidden="true"></i> Write a page</a>
        </span>
    </div>
@endif
<div class="wk-layout">
    <div class="wk-main">
        @include('wiki.blocks.stats')
        @include('wiki.blocks.dropped-by')
    </div>
    <div class="wk-side">
        @include('wiki.blocks.item-infobox')
    </div>
</div>
