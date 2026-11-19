{{-- Search results body (both designs). $q, $npcs, $items, $import --}}
@include('wiki.partials.search-form')

@if (mb_strlen($q) < 2)
    <p class="wk-empty">Type at least 2 characters, or an id.</p>
@elseif ($pages->isEmpty() && $npcs->isEmpty() && $items->isEmpty())
    <div class="wk-block wk-empty-state">
        <i class="fas fa-search" aria-hidden="true"></i>
        <p>Nothing matches &ldquo;{{ $q }}&rdquo;.</p>
    </div>
@else
    <div class="wk-results">
        @if ($pages->isNotEmpty())
            <section class="wk-block" aria-label="Pages">
                <div class="wk-block-head"><h2>Pages</h2><span class="wk-count">{{ $pages->count() }}{{ $pages->count() === 30 ? '+' : '' }}</span></div>
                <ul class="wk-pagelist">
                    @foreach ($pages as $p)
                        <li>
                            <a href="{{ $p->url() }}">{{ $p->title }}</a>
                            @unless ($p->isPublished()) <span class="wk-tag wk-tag-draft">Draft</span> @endunless
                            @if ($p->summary) <small>{{ $p->summary }}</small> @endif
                        </li>
                    @endforeach
                </ul>
            </section>
        @endif
        @if ($npcs->isNotEmpty())
            <section class="wk-block" aria-label="Monsters">
                <div class="wk-block-head"><h2>Monsters</h2><span class="wk-count">{{ $npcs->count() }}{{ $npcs->count() === 50 ? '+' : '' }}</span></div>
                <ul class="wk-linklist">
                    @foreach ($npcs as $npc)
                        <li><a href="{{ route('wiki.npc', $npc->npc_id) }}">{{ $npc->name }}</a> <small>lvl {{ number_format($npc->combat) }} &middot; id {{ $npc->npc_id }}</small></li>
                    @endforeach
                </ul>
            </section>
        @endif
        @if ($items->isNotEmpty())
            <section class="wk-block" aria-label="Items">
                <div class="wk-block-head"><h2>Items</h2><span class="wk-count">{{ $items->count() }}{{ $items->count() === 50 ? '+' : '' }}</span></div>
                <ul class="wk-linklist wk-linklist-items">
                    @foreach ($items as $item)
                        <li>
                            <a href="{{ route('wiki.item', $item->item_id) }}" class="wk-itemlink">
                                @include('wiki.partials.icon', ['itemId' => $item->item_id, 'name' => $item->name])
                                <span>{{ $item->name }}</span>
                            </a>
                            <small>id {{ $item->item_id }}</small>
                        </li>
                    @endforeach
                </ul>
            </section>
        @endif
    </div>
@endif
