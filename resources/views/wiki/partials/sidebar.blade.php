{{-- Wiki navigation sidebar (both designs). --}}
@php
    $wkUser = auth()->user();
    $wkCanEdit = $wkUser?->canEditWiki();
    $wkCategories = \App\Models\WikiCategory::ordered()->get(['name', 'slug']);
    $wkLink = fn (string $route, ...$params) => ['url' => route($route, ...$params), 'active' => request()->url() === route($route, ...$params)];
    $wkGroups = [
        'Navigation' => [
            ['Main page', 'wiki.index', [], 'house'],
            ['All lists', 'wiki.lists', [], 'list'],
            ['Random page', 'wiki.random', [], 'shuffle'],
        ],
        'Guides' => [
            ['Getting Started', 'wiki.page', ['getting-started']],
            ['Slayer', 'wiki.page', ['slayer']],
            ['Blood Slayer', 'wiki.page', ['blood-slayer']],
            ['Galactic Slayer', 'wiki.page', ['galactic-slayer']],
            ['Minigames', 'wiki.page', ['minigames']],
            ['Raids', 'wiki.page', ['raids']],
            ['Elite Bosses', 'wiki.page', ['elite-bosses']],
        ],
        'Monsters' => [
            ['Bosses', 'wiki.list', ['bosses']],
            ['Group bosses', 'wiki.list', ['group-bosses']],
            ['Global bosses', 'wiki.list', ['global-bosses']],
            ['Elite zones', 'wiki.list', ['elite']],
            ['Slayer monsters', 'wiki.list', ['slayer']],
        ],
        'Items' => [
            ['Pets', 'wiki.list', ['pets']],
            ['Bonds', 'wiki.list', ['bonds']],
            ['Rare drops', 'wiki.list', ['rare-drops']],
            ['Elite zone drops', 'wiki.list', ['elite-drops']],
            ['Armour sets', 'wiki.category', ['sets']],
            ['Shops', 'wiki.category', ['shops']],
        ],
    ];
@endphp

<button type="button" class="wk-navclose" aria-label="Close the wiki menu"><i class="fas fa-xmark" aria-hidden="true"></i></button>
<a href="{{ route('wiki.index') }}" class="wk-brand">
    <img src="{{ ($reforged ?? false) ? asset('assets/reforged/emblem.png') : asset('assets/aragon_rsps_icon.png') }}" alt="" width="56" height="56">
    <span>Aragon<br><b>Wiki</b></span>
</a>

@foreach ($wkGroups as $heading => $links)
    <nav class="wk-portlet" aria-label="{{ $heading }}">
        <h3>{{ $heading }}</h3>
        <ul>
            @foreach ($links as $link)
                @php $l = $wkLink($link[1], ...$link[2]); @endphp
                <li><a href="{{ $l['url'] }}" class="{{ $l['active'] ? 'is-active' : '' }}">@isset($link[3])<i class="fas fa-{{ $link[3] }}" aria-hidden="true"></i> @endisset{{ $link[0] }}</a></li>
            @endforeach
        </ul>
    </nav>
@endforeach

@if ($wkCategories->isNotEmpty())
    <nav class="wk-portlet" aria-label="Categories">
        <h3>Categories</h3>
        <ul>
            @foreach ($wkCategories as $c)
                @php $l = $wkLink('wiki.category', $c->slug); @endphp
                <li><a href="{{ $l['url'] }}" class="{{ $l['active'] ? 'is-active' : '' }}">{{ $c->name }}</a></li>
            @endforeach
        </ul>
    </nav>
@endif

@if ($wkCanEdit)
    <nav class="wk-portlet wk-portlet-tools" aria-label="Editing">
        <h3>Editing</h3>
        <ul>
            <li><a href="{{ route('wiki.manage.pages.create') }}"><i class="fas fa-plus" aria-hidden="true"></i> New page</a></li>
            <li><a href="{{ route('wiki.manage.changes') }}" class="{{ request()->routeIs('wiki.manage.changes') ? 'is-active' : '' }}">Recent changes</a></li>
            <li><a href="{{ route('wiki.manage.review') }}" class="{{ request()->routeIs('wiki.manage.review') ? 'is-active' : '' }}">Review</a></li>
            <li><a href="{{ route('wiki.manage.index') }}" class="{{ request()->routeIs('wiki.manage.index') ? 'is-active' : '' }}">All pages</a></li>
            <li><a href="{{ route('wiki.manage.categories.index') }}" class="{{ request()->routeIs('wiki.manage.categories.*') ? 'is-active' : '' }}">Categories</a></li>
            @if ($wkUser->isOwner())
                <li><a href="{{ route('admin.wiki.imports.index') }}">Game data <i class="fas fa-lock wk-owner" title="Owners only" aria-hidden="true"></i></a></li>
                <li><a href="{{ route('admin.wiki.editors.index') }}">Wiki editors <i class="fas fa-lock wk-owner" title="Owners only" aria-hidden="true"></i></a></li>
            @endif
        </ul>
    </nav>
@endif
