@extends('layouts.public')

{{-- Aragon Reforged design (owner preview) of wiki/lists.blade.php; same body. --}}

@section('title', 'Lists - Aragon Wiki')

@push('styles')
    <link rel="stylesheet" href="{{ asset('assets/wiki/wiki.css') }}?v={{ @filemtime(public_path('assets/wiki/wiki.css')) }}">
    <link rel="stylesheet" href="{{ asset('assets/reforged/reforged-wiki.css') }}?v={{ @filemtime(public_path('assets/reforged/reforged-wiki.css')) }}">
@endpush

@section('hero')
<section class="rf-pagehead">
    <div class="rf-wrap">
        <nav class="wk-crumbs" aria-label="Breadcrumb">
            <a href="{{ route('wiki.index') }}"><i class="fas fa-book-open" aria-hidden="true"></i> Wiki</a>
        </nav>
        <div class="rf-pagehead-kicker">Game data</div>
        <h1>Lists</h1>
        <p>Monsters, items and drops, straight from the game data.</p>
    </div>
    <img src="{{ asset('assets/reforged/emblem.png') }}" alt="" class="rf-pagehead-emblem">
</section>
@endsection

@section('content')
<div class="wk-page wk-reforged">
    @include('wiki.partials.private-note')
    @include('wiki.partials.lists-body')
</div>
@endsection

