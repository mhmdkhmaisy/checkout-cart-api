@extends('layouts.public')

{{-- A written wiki page, current design. The Reforged version is reforged/wiki/page.blade.php; same body. --}}

@section('title', $title . ' - Aragon Wiki')
@if ($page->summary) @section('description', $page->summary) @endif

@push('styles')
    <link rel="stylesheet" href="{{ asset('assets/wiki/wiki.css') }}?v={{ @filemtime(public_path('assets/wiki/wiki.css')) }}">
@endpush

@section('content')
<div class="wk-page">
    @include('wiki.partials.head', [
        'heading' => $title,
        'sub' => $page->summary,
        'crumbs' => array_merge($page->category ? [$page->category->name => route('wiki.category', $page->category->slug)] : [], [$title => null]),
    ])
    @include('wiki.partials.page-body')
</div>
@endsection

@push('scripts')
    <script src="{{ asset('assets/wiki/drop-odds.js') }}?v={{ @filemtime(public_path('assets/wiki/drop-odds.js')) }}"></script>
@endpush
