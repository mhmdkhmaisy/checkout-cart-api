@extends('wiki.layout')

{{-- Search results (both designs). --}}

@section('wiki-title', $q !== '' ? 'Search: ' . $q : 'Search')
@section('wiki-heading', 'Search results')
@section('wiki-ns', 'Special')

@section('wiki-body')
    @include('wiki.partials.search-body')
@endsection
