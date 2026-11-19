@extends('wiki.layout')

{{-- A written wiki page (both designs). --}}

@section('wiki-title', $title)
@if ($page->summary) @section('description', $page->summary) @endif
@section('wiki-ns', ['article' => 'Page', 'npc' => 'Monster', 'item' => 'Item'][$page->type] ?? 'Page')

@section('wiki-views')
    @include('wiki.partials.tabs', ['tabs' => [
        ['label' => 'Read', 'active' => true],
        $canEdit ? ['label' => 'Edit', 'icon' => 'pen', 'url' => route('wiki.manage.pages.edit', $page)] : null,
        $canEdit ? ['label' => 'History', 'icon' => 'clock-rotate-left', 'url' => route('wiki.manage.pages.history', $page)] : null,
    ]])
@endsection

@section('wiki-body')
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
