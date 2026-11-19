@extends('layouts.public')

{{-- Wiki, current design. The Reforged version is reforged/wiki/index.blade.php; both include the same body. --}}

@section('title', 'Aragon Wiki - Aragon RSPS')

@push('styles')
    <link rel="stylesheet" href="{{ asset('assets/wiki/wiki.css') }}?v={{ @filemtime(public_path('assets/wiki/wiki.css')) }}">
@endpush

@section('content')
<div class="wk-page">
    @include('wiki.partials.head', ['heading' => 'Aragon Wiki', 'sub' => 'Monsters, drops and items, straight from the game data.'])
    @include('wiki.partials.index-body')
</div>
@endsection
