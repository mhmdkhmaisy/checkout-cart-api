{{-- Wiki home body (both designs). $import, $groups (category => NPCs), $categoryLabels --}}
@include('wiki.partials.search-form')

@if (!$import)
    <div class="wk-block wk-empty-state">
        <i class="fas fa-book-open" aria-hidden="true"></i>
        <p>No game data is published yet. Owners publish an import in Admin &rsaquo; Wiki Data.</p>
    </div>
@else
    <div class="wk-index">
        @foreach ($groups as $key => $npcs)
            <section class="wk-block" aria-label="{{ $categoryLabels[$key] ?? $key }}">
                <div class="wk-block-head">
                    <h2>{{ $categoryLabels[$key] ?? $key }}</h2>
                    <span class="wk-count">{{ number_format($npcs->count()) }}</span>
                </div>
                <ul class="wk-linklist">
                    @foreach ($npcs as $npc)
                        <li>
                            <a href="{{ route('wiki.npc', $npc->npc_id) }}">{{ $npc->name }}</a>
                            <small>lvl {{ number_format($npc->combat) }}@if ($npc->slayer_level > 0) &middot; Slayer {{ $npc->slayer_level }}@endif</small>
                        </li>
                    @endforeach
                </ul>
            </section>
        @endforeach
    </div>
    <p class="wk-footnote">
        {{ number_format($import->counts['npcs'] ?? 0) }} monsters and {{ number_format($import->counts['items'] ?? 0) }} items.
        Items are reached through the monsters that drop them, or through search. Guides and articles come next.
    </p>
@endif
