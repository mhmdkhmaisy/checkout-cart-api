@extends('layouts.public')

{{--
    The wiki's own chrome, in both designs (a classic wiki layout: navigation sidebar, page tabs, search, one article
    sheet). layouts.public resolves to the Reforged layout for owners previewing it; $reforged switches on the
    Reforged styling (public/assets/reforged/reforged-wiki.css), so there are no reforged/wiki/* views.

    Sections a page sets:
      wiki-title    browser title (" - Aragon Wiki" is added)
      wiki-heading  the h1 (defaults to wiki-title)
      wiki-ns       left tab label: Page, Monster, Item, Special, Category... (default Page)
      wiki-views    right tabs, usually @include('wiki.partials.tabs', ['tabs' => [...]]); default: Read
      wiki-lead     optional first paragraph (description of a list or category)
      wiki-body     the article
      wiki-cats     optional category links shown under the article
      wiki-foot     optional small print under the sheet (last edited...)
    Pages push scripts to the 'scripts' stack as before.
--}}

@section('title', trim($__env->yieldContent('wiki-title')) . ' - Aragon Wiki')

@push('styles')
    <link rel="stylesheet" href="{{ asset('assets/wiki/wiki.css') }}?v={{ @filemtime(public_path('assets/wiki/wiki.css')) }}">
    @if ($reforged ?? false)
        <link rel="stylesheet" href="{{ asset('assets/reforged/reforged-wiki.css') }}?v={{ @filemtime(public_path('assets/reforged/reforged-wiki.css')) }}">
    @endif
@endpush

@section('content')
<div class="wk-page wk-wiki {{ ($reforged ?? false) ? 'wk-reforged' : '' }} @yield('wiki-class')">
    @include('wiki.partials.private-note')

    <div class="wk-shell">
        <aside class="wk-sidebar" id="wkSidebar" aria-label="Wiki navigation">
            @include('wiki.partials.sidebar')
        </aside>

        <div class="wk-col">
            <div class="wk-topbar">
                <button type="button" class="wk-navtoggle" aria-controls="wkSidebar" aria-expanded="false">
                    <i class="fas fa-bars" aria-hidden="true"></i><span>Wiki menu</span>
                </button>
                <nav class="wk-ptabs wk-ptabs-ns" aria-label="Page type">
                    <span class="wk-ptab is-active">@yield('wiki-ns', 'Page')</span>
                </nav>
                <nav class="wk-ptabs wk-ptabs-views" aria-label="Page views">
                    @hasSection('wiki-views')
                        @yield('wiki-views')
                    @else
                        <span class="wk-ptab is-active">Read</span>
                    @endif
                </nav>
                <form class="wk-topsearch" action="{{ route('wiki.search') }}" method="GET" role="search">
                    <input type="search" name="q" value="{{ request()->routeIs('wiki.search') ? request('q') : '' }}" placeholder="Search Aragon Wiki" aria-label="Search the wiki" minlength="2" required>
                    <button type="submit" aria-label="Search"><i class="fas fa-search" aria-hidden="true"></i></button>
                </form>
            </div>

            <div class="wk-sheet" id="wkSheet">
                <h1 class="wk-firsthead">
                    @hasSection('wiki-heading') @yield('wiki-heading') @else @yield('wiki-title') @endif
                </h1>
                <div class="wk-tagline">From the Aragon Wiki</div>
                @hasSection('wiki-lead')
                    <p class="wk-lead">@yield('wiki-lead')</p>
                @endif

                @yield('wiki-body')

                @hasSection('wiki-cats')
                    <div class="wk-catlinks">@yield('wiki-cats')</div>
                @endif
            </div>
            @hasSection('wiki-foot')
                <div class="wk-sheetfoot">@yield('wiki-foot')</div>
            @endif
        </div>
    </div>
</div>
@endsection

@push('scripts')
<script>
    (function () {
        var btn = document.querySelector('.wk-navtoggle');
        var bar = document.getElementById('wkSidebar');
        if (!btn || !bar) return;
        // Below 1000px the sidebar is a drawer: the menu button opens it; the close button, Escape or a click
        // outside close it.
        function set(open) {
            bar.classList.toggle('is-open', open);
            document.documentElement.classList.toggle('wk-drawer-open', open);
            btn.setAttribute('aria-expanded', open ? 'true' : 'false');
        }
        btn.addEventListener('click', function (e) { e.stopPropagation(); set(!bar.classList.contains('is-open')); });
        bar.querySelector('.wk-navclose').addEventListener('click', function () { set(false); btn.focus(); });
        document.addEventListener('keydown', function (e) { if (e.key === 'Escape' && bar.classList.contains('is-open')) set(false); });
        document.addEventListener('click', function (e) { if (bar.classList.contains('is-open') && !bar.contains(e.target)) set(false); });
    })();
</script>
@endpush
