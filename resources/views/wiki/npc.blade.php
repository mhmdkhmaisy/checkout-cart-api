@extends('wiki.layout')

{{-- An NPC's game data, when no page has been written about it (both designs). --}}

@section('wiki-title', $npc->name)
@section('wiki-ns', $npc->category === 'SHOPKEEPERS' ? 'Shopkeeper' : 'Monster')

@section('wiki-views')
    @include('wiki.partials.tabs', ['tabs' => [
        ['label' => 'Read', 'active' => true],
        auth()->user()?->canEditWiki() ? ['label' => 'Create page', 'icon' => 'pen', 'url' => route('wiki.manage.pages.create', ['type' => 'npc', 'subject' => $npc->npc_id])] : null,
    ]])
    @include('wiki.partials.hide-toggle', ['type' => 'npc', 'id' => $npc->npc_id, 'hidden' => $hidden ?? false])
@endsection

@section('wiki-body')
    @if ($hidden ?? false)
        <div class="wk-notice wk-notice-hidden"><span class="wk-tag wk-tag-draft">Hidden</span> This {{ 'NPC' }} is hidden from the wiki: readers get a not-found page. Only owners and wiki editors see it.</div>
    @endif

    @include('wiki.partials.npc-body')
@endsection

@section('wiki-cats')
    @include('wiki.partials.data-cats', ['npc' => $npc])
@endsection

@push('scripts')
    <script src="{{ asset('assets/wiki/drop-odds.js') }}?v={{ @filemtime(public_path('assets/wiki/drop-odds.js')) }}"></script>
@endpush
