@extends('wiki.layout')

{{-- An NPC or item id that isn't in the published data (both designs). --}}

@section('wiki-title', 'Not found')
@section('wiki-ns', 'Special')

@section('wiki-body')
    @include('wiki.partials.missing-body')
@endsection
