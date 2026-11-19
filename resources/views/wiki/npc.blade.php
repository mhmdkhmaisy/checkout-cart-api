@extends('wiki.layout')

{{-- An NPC's game data, when no page has been written about it (both designs). --}}

@section('wiki-title', $npc->name)
@section('wiki-ns', 'Monster')

@section('wiki-views')
    @include('wiki.partials.tabs', ['tabs' => [
        ['label' => 'Read', 'active' => true],
        auth()->user()?->canEditWiki() ? ['label' => 'Create page', 'icon' => 'pen', 'url' => route('wiki.manage.pages.create', ['type' => 'npc', 'subject' => $npc->npc_id])] : null,
    ]])
@endsection

@section('wiki-body')
    @include('wiki.partials.npc-body')
@endsection

@section('wiki-cats')
    @include('wiki.partials.data-cats', ['npc' => $npc])
@endsection

@push('scripts')
    <script src="{{ asset('assets/wiki/drop-odds.js') }}?v={{ @filemtime(public_path('assets/wiki/drop-odds.js')) }}"></script>
@endpush
