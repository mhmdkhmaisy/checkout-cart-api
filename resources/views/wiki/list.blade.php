@extends('wiki.layout')

{{-- A derived list (both designs). --}}

@section('wiki-title', $list['title'])
@section('wiki-ns', 'List')
@section('wiki-lead', $list['description'])

@section('wiki-body')
    @include('wiki.blocks.list', ['embedded' => false])
@endsection

@section('wiki-cats')
    <span class="wk-catlinks-label">Lists:</span> <a href="{{ route('wiki.lists') }}">All lists</a>
@endsection

@push('scripts')
    <script src="{{ asset('assets/wiki/drop-odds.js') }}?v={{ @filemtime(public_path('assets/wiki/drop-odds.js')) }}"></script>
@endpush
