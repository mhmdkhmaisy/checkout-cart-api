@extends('layouts.public')

{{-- A derived list, current design. The Reforged version is reforged/wiki/list.blade.php; same block. --}}

@section('title', $list['title'] . ' - Aragon Wiki')

@push('styles')
    <link rel="stylesheet" href="{{ asset('assets/wiki/wiki.css') }}?v={{ @filemtime(public_path('assets/wiki/wiki.css')) }}">
@endpush

@section('content')
<div class="wk-page">
    @include('wiki.partials.head', ['heading' => $list['title'], 'sub' => $list['description'], 'crumbs' => ['Lists' => route('wiki.lists'), $list['title'] => null]])
    @include('wiki.blocks.list', ['embedded' => false])
</div>
@endsection

@push('scripts')
    <script src="{{ asset('assets/wiki/drop-odds.js') }}?v={{ @filemtime(public_path('assets/wiki/drop-odds.js')) }}"></script>
@endpush
