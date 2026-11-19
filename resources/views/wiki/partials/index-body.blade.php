{{-- Wiki home body (both designs). $import, $groups (category => NPCs), $categoryLabels, $categories (with listed,
     total), $recent, $pageCount --}}
@if (auth()->user()?->canEditWiki())
    <div class="wk-pagebar">
        <span class="wk-pagebar-note"><i class="fas fa-pen-nib" aria-hidden="true"></i> You can edit the wiki.</span>
        <span class="wk-pagebar-actions">
            <a href="{{ route('wiki.manage.pages.create') }}" class="wk-btn wk-btn-sm"><i class="fas fa-plus" aria-hidden="true"></i> New page</a>
            <a href="{{ route('wiki.manage.index') }}" class="wk-btn wk-btn-sm wk-btn-ghost"><i class="fas fa-list" aria-hidden="true"></i> Manage</a>
        </span>
    </div>
@endif

@include('wiki.partials.search-form')

<nav class="wk-quicklinks" aria-label="Lists">
    <a href="{{ route('wiki.lists') }}"><i class="fas fa-list" aria-hidden="true"></i> All lists</a>
    <a href="{{ route('wiki.list', 'bosses') }}">Bosses</a>
    <a href="{{ route('wiki.list', 'slayer') }}">Slayer</a>
    <a href="{{ route('wiki.list', 'pets') }}">Pets</a>
    <a href="{{ route('wiki.list', 'rare-drops') }}">Rare drops</a>
</nav>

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
    <p class="wk-footnote">
        {{ number_format($pageCount) }} written {{ $pageCount === 1 ? 'page' : 'pages' }},
        {{ number_format($import->counts['npcs'] ?? 0) }} monsters and {{ number_format($import->counts['items'] ?? 0) }} items from the game data.
        Items are reached through the monsters that drop them, or through search.
    </p>
@endif
