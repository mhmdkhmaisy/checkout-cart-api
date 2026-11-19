{{-- Not in the published data. $kind, $id, $import --}}
@include('wiki.partials.search-form')
<div class="wk-block wk-empty-state">
    <i class="fas fa-ghost" aria-hidden="true"></i>
    @if ($import)
        <p>There is no {{ $kind }} with id {{ $id }} in the published game data. It may have been removed from the game, or hidden from the wiki.</p>
    @else
        <p>No game data is published yet.</p>
    @endif
    <p><a href="{{ route('wiki.index') }}">Back to the wiki</a></p>
</div>
