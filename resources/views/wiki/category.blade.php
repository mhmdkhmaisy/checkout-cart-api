@extends('layouts.public')

{{-- Wiki category, current design. The Reforged version is reforged/wiki/category.blade.php; same body. --}}

@section('title', $category->name . ' - Aragon Wiki')

@push('styles')
    <link rel="stylesheet" href="{{ asset('assets/wiki/wiki.css') }}?v={{ @filemtime(public_path('assets/wiki/wiki.css')) }}">
@endpush

@section('content')
<div class="wk-page">
    @include('wiki.partials.head', ['heading' => $category->name, 'sub' => $category->description, 'crumbs' => [$category->name => null]])
    @include('wiki.partials.category-body')
</div>
@endsection
