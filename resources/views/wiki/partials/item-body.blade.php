{{-- Item page body (both designs). Default layout of an item page: infobox, stats and dropped-by. --}}
@php
    $dropperCount = $droppedBy->pluck('npc.npc_id')->unique()->count();
    $slotName = \App\Services\Wiki\WikiFormat::slot($item->slot);
@endphp
@if (auth()->user()?->canEditWiki())
    <div class="wk-notice">No page has been written about {{ $item->name }} yet; this is its game data. Use <b>Create page</b> to write one.</div>
@endif
<div class="wk-layout">
    <div class="wk-side">
        @include('wiki.blocks.item-infobox')
    </div>
    <div class="wk-main">
        <p class="wk-intro">
            <b>{{ $item->name }}</b> is @if ($item->isPet()) a pet. @elseif ($slotName) an item worn in the {{ strtolower($slotName) }} slot{{ $item->two_handed ? ' (two-handed)' : '' }}. @else an item. @endif
            @if ($item->is_bond) It is a bond. @endif
            @if ($dropperCount) It is dropped by {{ $dropperCount }} {{ $dropperCount === 1 ? 'monster' : 'monsters' }}. @endif
            @if (!$item->tradeable) It cannot be traded. @endif
        </p>
        @if ($item->pet_npc_id !== null)
            <h2>Effects</h2>
            @if ($item->pet_effects)
                <ul>@foreach ($item->pet_effects as $effect)<li>{{ $effect }}</li>@endforeach</ul>
            @else
                <p>None: it follows you around for looks only.</p>
            @endif
        @endif
        @include('wiki.blocks.stats')
        @if (isset(app(\App\Services\Wiki\WikiData::class)->lootItemIds()[$item->item_id]))
            <h2>{{ ['chest' => 'Chest rewards', 'goodiebag' => 'Rewards'][app(\App\Services\Wiki\WikiData::class)->lootItemIds()[$item->item_id]] ?? 'Contents' }}</h2>
            {!! app(\App\Services\Wiki\WikiBlocks::class)->lootBlock($item->item_id) !!}
        @endif
        @include('wiki.blocks.dropped-by')
    </div>
</div>
