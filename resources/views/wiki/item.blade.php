@extends('wiki.layout')

{{-- An item's game data, when no page has been written about it (both designs). --}}

@section('wiki-title', $item->name)
@section('wiki-ns', 'Item')

@section('wiki-views')
    @include('wiki.partials.tabs', ['tabs' => [
        ['label' => 'Read', 'active' => true],
        auth()->user()?->canEditWiki() ? ['label' => 'Create page', 'icon' => 'pen', 'url' => route('wiki.manage.pages.create', ['type' => 'item', 'subject' => $item->item_id])] : null,
    ]])
@endsection

@section('wiki-body')
    @include('wiki.partials.item-body')
@endsection

@section('wiki-cats')
    @include('wiki.partials.data-cats', ['item' => $item])
@endsection

@push('scripts')
    <script src="{{ asset('assets/wiki/drop-odds.js') }}?v={{ @filemtime(public_path('assets/wiki/drop-odds.js')) }}"></script>
@endpush
