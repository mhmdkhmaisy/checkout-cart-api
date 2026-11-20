{{-- NPC page body (both designs). Default layout of an NPC page: infobox and drops (docs/wiki-plan.md, section 4). --}}
@php
    $dropCount = $drops->count();
@endphp
@if (auth()->user()?->canEditWiki())
    <div class="wk-notice">No page has been written about {{ $npc->name }} yet; this is its game data. Use <b>Create page</b> to write one.</div>
@endif
<div class="wk-layout">
    <div class="wk-side">
        @include('wiki.blocks.npc-infobox')
    </div>
    <div class="wk-main">
        @if ($npc->category === 'SHOPKEEPERS')
        <p class="wk-intro"><b>{{ $npc->name }}</b> is a <a href="{{ route('wiki.list', 'shopkeepers') }}">shopkeeper</a>.</p>
        @else
        <p class="wk-intro">
            <b>{{ $npc->name }}</b> is a {{ $npc->attackable ? 'monster' : 'non-player character' }} with a combat level of {{ number_format($npc->combat) }}{{ $categoryLabel ? ',' : '.' }}
            @if ($categoryLabel)
                listed with the <a href="{{ route('wiki.list', \App\Services\Wiki\WikiLists::CATEGORY_LISTS[$npc->category] ?? 'monsters') }}">{{ strtolower($categoryLabel) }}</a> teleports.
            @endif
            It has {{ number_format($npc->hitpoints) }} hitpoints and hits up to {{ number_format($npc->max_hit) }}.
            @if ($npc->slayer_task) It can be given as {{ in_array($npc->slayer_task, ['Easy']) ? 'an' : 'a' }} {{ $npc->slayer_task }} Slayer task. @endif
            @if ($dropCount) Its drop table has {{ $dropCount }} {{ $dropCount === 1 ? 'entry' : 'entries' }}. @endif
        </p>
        @endif
        @unless ($npc->category === 'SHOPKEEPERS' && $drops->isEmpty())
            @include('wiki.blocks.drops')
        @endunless
    </div>
</div>
