@extends('layouts.public')

{{-- Wiki, current design. The Reforged version is reforged/wiki/missing.blade.php; both include the same body. --}}

@section('title', 'Not found - Aragon Wiki')

@push('styles')
    <link rel="stylesheet" href="{{ asset('assets/wiki/wiki.css') }}?v={{ @filemtime(public_path('assets/wiki/wiki.css')) }}">
@endpush

@section('content')
<div class="wk-page">
    @include('wiki.partials.head', ['heading' => 'Not found', 'crumbs' => ['Not found' => null]])
    @include('wiki.partials.missing-body')
</div>
@endsection
