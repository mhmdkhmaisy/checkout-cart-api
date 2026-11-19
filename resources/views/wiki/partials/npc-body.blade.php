{{-- NPC page body (both designs). Default layout of an NPC page: infobox and drops (docs/wiki-plan.md, section 4). --}}
<div class="wk-layout">
    <div class="wk-main">
        @include('wiki.blocks.drops')
    </div>
    <div class="wk-side">
        @include('wiki.blocks.npc-infobox')
    </div>
</div>
