@extends('layouts.public')

{{-- Derived lists index, current design. The Reforged version is reforged/wiki/lists.blade.php; same body. --}}

@section('title', 'Lists - Aragon Wiki')

@push('styles')
    <link rel="stylesheet" href="{{ asset('assets/wiki/wiki.css') }}?v={{ @filemtime(public_path('assets/wiki/wiki.css')) }}">
@endpush

@section('content')
<div class="wk-page">
    @include('wiki.partials.head', ['heading' => 'Lists', 'sub' => 'Monsters, items and drops, straight from the game data.', 'crumbs' => ['Lists' => null]])
    @include('wiki.partials.lists-body')
</div>
@endsection
