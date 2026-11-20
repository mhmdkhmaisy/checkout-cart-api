@extends('wiki.layout')

{{-- A written wiki page (both designs). --}}

@section('wiki-title', $title)
@if ($page->summary) @section('description', $page->summary) @endif
@section('wiki-ns', $page->type === 'npc' && ($subject ?? null)?->category === 'SHOPKEEPERS' ? 'Shopkeeper' : (['article' => 'Page', 'npc' => 'Monster', 'item' => 'Item'][$page->type] ?? 'Page'))

@section('wiki-views')
    @include('wiki.partials.tabs', ['tabs' => [
        ['label' => 'Read', 'active' => true],
        $canEdit ? ['label' => 'Edit', 'icon' => 'pen', 'url' => route('wiki.manage.pages.edit', $page)] : null,
        $canEdit ? ['label' => 'History', 'icon' => 'clock-rotate-left', 'url' => route('wiki.manage.pages.history', $page)] : null,
    ]])
    @if ($page->type !== 'article' && $page->subject_id)
        @include('wiki.partials.hide-toggle', ['type' => $page->type, 'id' => (int) $page->subject_id, 'hidden' => $hidden ?? false])
    @endif
@endsection

@section('wiki-body')
    @if ($hidden ?? false)
        <div class="wk-notice wk-notice-hidden"><span class="wk-tag wk-tag-draft">Hidden</span> This {{ $page->type === 'npc' ? 'NPC' : 'item' }} is hidden from the wiki: readers get a not-found page. Only owners and wiki editors see it.</div>
    @endif

    @include('wiki.partials.page-body')
@endsection

@section('wiki-cats')
    @if ($page->category)
        <span class="wk-catlinks-label">Category:</span> <a href="{{ route('wiki.category', $page->category->slug) }}">{{ $page->category->name }}</a>
    @endif
    @if ($subject)
        @include('wiki.partials.data-cats', [$page->type => $subject, 'inline' => (bool) $page->category])
    @endif
@endsection

@section('wiki-foot')
    This page was last edited {{ $page->updated_at->diffForHumans() }}@if ($page->editor) by {{ $page->editor->username }}@endif.
@endsection

@push('scripts')
    <script src="{{ asset('assets/wiki/drop-odds.js') }}?v={{ @filemtime(public_path('assets/wiki/drop-odds.js')) }}"></script>
@endpush
