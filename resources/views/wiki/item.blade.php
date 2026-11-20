@extends('wiki.layout')

{{-- An item's game data, when no page has been written about it (both designs). --}}

@section('wiki-title', $item->name)
@section('wiki-ns', 'Item')

@section('wiki-views')
    @include('wiki.partials.tabs', ['tabs' => [
        ['label' => 'Read', 'active' => true],
        auth()->user()?->canEditWiki() ? ['label' => 'Create page', 'icon' => 'pen', 'url' => route('wiki.manage.pages.create', ['type' => 'item', 'subject' => $item->item_id])] : null,
    ]])
    @include('wiki.partials.hide-toggle', ['type' => 'item', 'id' => $item->item_id, 'hidden' => $hidden ?? false])
@endsection

@section('wiki-body')
    @if ($hidden ?? false)
        <div class="wk-notice wk-notice-hidden"><span class="wk-tag wk-tag-draft">Hidden</span> This {{ 'item' }} is hidden from the wiki: readers get a not-found page. Only owners and wiki editors see it.</div>
    @endif

    @include('wiki.partials.item-body')
@endsection

@section('wiki-cats')
    @include('wiki.partials.data-cats', ['item' => $item])
@endsection

@push('scripts')
    <script src="{{ asset('assets/wiki/drop-odds.js') }}?v={{ @filemtime(public_path('assets/wiki/drop-odds.js')) }}"></script>
@endpush
