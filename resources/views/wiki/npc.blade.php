@extends('layouts.public')

{{-- Wiki, current design. The Reforged version is reforged/wiki/npc.blade.php; both include the same body. --}}

@section('title', $npc->name . ' - Aragon Wiki')

@push('styles')
    <link rel="stylesheet" href="{{ asset('assets/wiki/wiki.css') }}?v={{ @filemtime(public_path('assets/wiki/wiki.css')) }}">
@endpush

@section('content')
<div class="wk-page">
    @include('wiki.partials.head', ['heading' => $npc->name, 'sub' => 'Combat level ' . number_format($npc->combat) . ($categoryLabel ? ' · ' . $categoryLabel : ''), 'crumbs' => [$categoryLabel ?? 'Monsters' => null, $npc->name => null]])
    @include('wiki.partials.npc-body')
</div>
@endsection

@push('scripts')
    <script src="{{ asset('assets/wiki/drop-odds.js') }}?v={{ @filemtime(public_path('assets/wiki/drop-odds.js')) }}"></script>
@endpush
