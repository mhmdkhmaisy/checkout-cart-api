@extends('layouts.public')

{{-- Wiki, current design. The Reforged version is reforged/wiki/item.blade.php; both include the same body. --}}

@section('title', $item->name . ' - Aragon Wiki')

@push('styles')
    <link rel="stylesheet" href="{{ asset('assets/wiki/wiki.css') }}?v={{ @filemtime(public_path('assets/wiki/wiki.css')) }}">
@endpush

@section('content')
<div class="wk-page">
    @include('wiki.partials.head', ['heading' => $item->name, 'sub' => \App\Services\Wiki\WikiFormat::slot($item->slot) ?? 'Item', 'crumbs' => ['Items' => null, $item->name => null]])
    @include('wiki.partials.item-body')
</div>
@endsection

@push('scripts')
    <script src="{{ asset('assets/wiki/drop-odds.js') }}?v={{ @filemtime(public_path('assets/wiki/drop-odds.js')) }}"></script>
@endpush
