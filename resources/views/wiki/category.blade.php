@extends('wiki.layout')

{{-- A page category (both designs). --}}

@section('wiki-title', 'Category: ' . $category->name)
@section('wiki-ns', 'Category')
@if ($category->description) @section('wiki-lead', $category->description) @endif

@section('wiki-body')
    @include('wiki.partials.category-body')
@endsection
