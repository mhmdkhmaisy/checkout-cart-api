{{-- Item page body (both designs). Default layout of an item page: infobox, stats and dropped-by. --}}
<div class="wk-layout">
    <div class="wk-main">
        @include('wiki.blocks.stats')
        @include('wiki.blocks.dropped-by')
    </div>
    <div class="wk-side">
        @include('wiki.blocks.item-infobox')
    </div>
</div>
