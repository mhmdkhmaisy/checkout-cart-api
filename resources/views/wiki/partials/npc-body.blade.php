{{-- NPC page body (both designs). Default layout of an NPC page: infobox and drops (docs/wiki-plan.md, section 4). --}}
@if (auth()->user()?->canEditWiki())
    <div class="wk-pagebar">
        <span class="wk-pagebar-note">No page has been written about {{ $npc->name }} yet; this is its game data.</span>
        <span class="wk-pagebar-actions">
            <a href="{{ route('wiki.manage.pages.create', ['type' => 'npc', 'subject' => $npc->npc_id]) }}" class="wk-btn wk-btn-sm"><i class="fas fa-pen" aria-hidden="true"></i> Write a page</a>
        </span>
    </div>
@endif
<div class="wk-layout">
    <div class="wk-main">
        @include('wiki.blocks.drops')
    </div>
    <div class="wk-side">
        @include('wiki.blocks.npc-infobox')
    </div>
</div>
