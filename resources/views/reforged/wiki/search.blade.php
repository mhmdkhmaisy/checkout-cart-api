@extends('layouts.public')

{{-- Wiki, Aragon Reforged design (owner preview). Same variables and body as wiki/search.blade.php; the wk-* markup
     is restyled by public/assets/reforged/reforged-wiki.css. --}}

@section('title', 'Search: ' . $q . ' - Aragon Wiki')

@push('styles')
    <link rel="stylesheet" href="{{ asset('assets/wiki/wiki.css') }}?v={{ @filemtime(public_path('assets/wiki/wiki.css')) }}">
    <link rel="stylesheet" href="{{ asset('assets/reforged/reforged-wiki.css') }}?v={{ @filemtime(public_path('assets/reforged/reforged-wiki.css')) }}">
@endpush

@section('hero')
<section class="rf-pagehead">
    <div class="rf-wrap">
        <nav class="wk-crumbs" aria-label="Breadcrumb">
            <a href="{{ route('wiki.index') }}"><i class="fas fa-book-open" aria-hidden="true"></i> Wiki</a>
            @foreach (['Search' => null] as $label => $url)
                <span aria-hidden="true">&rsaquo;</span>
                @if ($url) <a href="{{ $url }}">{{ $label }}</a> @else <span>{{ $label }}</span> @endif
            @endforeach
        </nav>
        <div class="rf-pagehead-kicker">Wiki search</div>
        <h1>{{ 'Search' }}</h1>
        <p>{{ $q !== '' ? 'Results for “' . $q . '”' : 'Find any monster or item by name or id.' }}</p>
    </div>
    <img src="{{ asset('assets/reforged/emblem.png') }}" alt="" class="rf-pagehead-emblem">
</section>
@endsection

@section('content')
<div class="wk-page wk-reforged">
    @include('wiki.partials.private-note')
    @include('wiki.partials.search-body')
</div>
@endsection
