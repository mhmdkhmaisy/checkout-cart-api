@extends('wiki.layout')

{{-- Wiki main page (both designs; see wiki/layout.blade.php). --}}

@section('wiki-title', 'Main page')
@section('wiki-heading', 'Aragon Wiki')
@section('wiki-ns', 'Main page')

@section('wiki-body')
    @include('wiki.partials.index-body')
@endsection
