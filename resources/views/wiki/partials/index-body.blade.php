{{-- Wiki main page body (both designs). $import, $groups (category => NPCs), $categoryLabels, $categories (with listed,
     total), $recent, $pageCount --}}
<section class="wk-welcome" aria-label="Welcome">
    <p>
        The official wiki for <b>Aragon</b>, written by the team and built on the game's own data:
        @if ($import)
            <b>{{ number_format($pageCount) }}</b> written {{ $pageCount === 1 ? 'page' : 'pages' }},
            <b>{{ number_format($import->counts['npcs'] ?? 0) }}</b> monsters and <b>{{ number_format($import->counts['items'] ?? 0) }}</b> items.
        @else
            <b>{{ number_format($pageCount) }}</b> written {{ $pageCount === 1 ? 'page' : 'pages' }}.
        @endif
    </p>
    @include('wiki.partials.search-form')
    <nav class="wk-quicklinks" aria-label="Popular lists">
        <a href="{{ route('wiki.list', 'bosses') }}">Bosses</a>
        <a href="{{ route('wiki.list', 'slayer') }}">Slayer monsters</a>
        <a href="{{ route('wiki.list', 'pets') }}">Pets</a>
        <a href="{{ route('wiki.list', 'rare-drops') }}">Rare drops</a>
        <a href="{{ route('wiki.lists') }}">All lists &rsaquo;</a>
    </nav>
</section>

@if ($categories->isNotEmpty() || $recent->isNotEmpty())
    <div class="wk-home-pages">
        @foreach ($categories as $category)
            <section class="wk-block" aria-label="{{ $category->name }}">
                <div class="wk-block-head">
                    <h2><a href="{{ route('wiki.category', $category->slug) }}">{{ $category->name }}</a></h2>
                    <span class="wk-count">{{ $category->total }}</span>
                </div>
                <ul class="wk-pagelist wk-pagelist-compact">
                    @foreach ($category->listed as $p)
                        <li><a href="{{ $p->url() }}">{{ $p->title }}</a>@unless ($p->isPublished()) <span class="wk-tag wk-tag-draft">Draft</span>@endunless</li>
                    @endforeach
                </ul>
                @if ($category->total > $category->listed->count())
                    <a href="{{ route('wiki.category', $category->slug) }}" class="wk-more">All {{ $category->total }} pages &rsaquo;</a>
                @endif
            </section>
        @endforeach
        @if ($recent->isNotEmpty())
            <section class="wk-block" aria-label="Recently updated">
                <div class="wk-block-head"><h2>Recently updated</h2></div>
                <ul class="wk-pagelist wk-pagelist-compact">
                    @foreach ($recent as $p)
                        <li><a href="{{ $p->url() }}">{{ $p->title }}</a> <small>{{ $p->updated_at->diffForHumans() }}</small></li>
                    @endforeach
                </ul>
            </section>
        @endif
    </div>
@endif

@if (!$import)
    <div class="wk-block wk-empty-state">
        <i class="fas fa-book-open" aria-hidden="true"></i>
        <p>No game data is published yet. Owners publish an import in Admin &rsaquo; Wiki Data.</p>
    </div>
@else
    <h2 class="wk-section-title">Monsters</h2>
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
@endif
