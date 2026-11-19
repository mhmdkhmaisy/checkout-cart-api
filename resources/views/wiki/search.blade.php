@extends('layouts.public')

{{-- Wiki, current design. The Reforged version is reforged/wiki/search.blade.php; both include the same body. --}}

@section('title', 'Search: ' . $q . ' - Aragon Wiki')

@push('styles')
    <link rel="stylesheet" href="{{ asset('assets/wiki/wiki.css') }}?v={{ @filemtime(public_path('assets/wiki/wiki.css')) }}">
@endpush

@section('content')
<div class="wk-page">
    @include('wiki.partials.head', ['heading' => 'Search', 'sub' => $q !== '' ? 'Results for “' . $q . '”' : null, 'crumbs' => ['Search' => null]])
    @include('wiki.partials.search-body')
</div>
@endsection
