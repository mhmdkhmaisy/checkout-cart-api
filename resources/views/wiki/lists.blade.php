@extends('wiki.layout')

{{-- Derived lists index (both designs). --}}

@section('wiki-title', 'Lists')
@section('wiki-ns', 'Special')
@section('wiki-lead', 'Monsters, items and drops, built straight from the game data.')

@section('wiki-body')
    @include('wiki.partials.lists-body')
@endsection
