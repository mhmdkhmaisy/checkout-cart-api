@extends('layouts.public')

{{-- A written wiki page, Aragon Reforged design (owner preview). Same variables and body as wiki/page.blade.php. --}}

@section('title', $title . ' - Aragon Wiki')
@if ($page->summary) @section('description', $page->summary) @endif

@push('styles')
    <link rel="stylesheet" href="{{ asset('assets/wiki/wiki.css') }}?v={{ @filemtime(public_path('assets/wiki/wiki.css')) }}">
    <link rel="stylesheet" href="{{ asset('assets/reforged/reforged-wiki.css') }}?v={{ @filemtime(public_path('assets/reforged/reforged-wiki.css')) }}">
@endpush

@section('hero')
<section class="rf-pagehead">
    <div class="rf-wrap">
        <nav class="wk-crumbs" aria-label="Breadcrumb">
            <a href="{{ route('wiki.index') }}"><i class="fas fa-book-open" aria-hidden="true"></i> Wiki</a>
            @if ($page->category)
                <span aria-hidden="true">&rsaquo;</span>
                <a href="{{ route('wiki.category', $page->category->slug) }}">{{ $page->category->name }}</a>
            @endif
        </nav>
        <div class="rf-pagehead-kicker">{{ ['npc' => 'Monster', 'item' => 'Item'][$page->type] ?? ($page->category->name ?? 'Guide') }}</div>
        <h1>{{ $title }}</h1>
        @if ($page->summary) <p>{{ $page->summary }}</p> @endif
    </div>
    <img src="{{ asset('assets/reforged/emblem.png') }}" alt="" class="rf-pagehead-emblem">
</section>
@endsection

@section('content')
<div class="wk-page wk-reforged">
    @include('wiki.partials.private-note')
    @include('wiki.partials.page-body')
</div>
@endsection

@push('scripts')
    <script src="{{ asset('assets/wiki/drop-odds.js') }}?v={{ @filemtime(public_path('assets/wiki/drop-odds.js')) }}"></script>
@endpush
