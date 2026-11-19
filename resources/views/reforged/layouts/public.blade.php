<!DOCTYPE html>
<html lang="en">
<head>
    {{-- Aragon Reforged version of layouts/public. Shown only to owners with the Reforged preview on.
         Same sections/stacks as the current layout (title, description, styles, content, scripts), plus an
         optional full-width `hero` section rendered above the main container. --}}
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="robots" content="noindex, nofollow">
    <title>@yield('title', 'Aragon Reforged')</title>
    <meta name="description" content="@yield('description', 'Aragon Reforged: an Old School RuneScape private server, rebuilt from the ground up.')">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <meta name="theme-color" content="#0b0b0f">

    <link rel="icon" type="image/png" href="{{ asset('assets/reforged/icon.png') }}">

    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Cinzel:wght@600;700;800;900&family=Inter:wght@400;500;600;700&family=Silkscreen&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>

    <link rel="stylesheet" href="{{ asset('assets/reforged/reforged.css') }}?v={{ @filemtime(public_path('assets/reforged/reforged.css')) }}">

    @stack('styles')
</head>
<body class="reforged">
    @include('components.reforged-preview-bar')

    @php
        $rfNav = [
            ['label' => 'Home', 'route' => 'home', 'active' => 'home'],
            ['label' => 'News', 'route' => 'updates', 'active' => 'updates*'],
            ['label' => 'Store', 'route' => 'store.index', 'active' => 'store.*'],
            ['label' => 'Vote', 'route' => 'vote.index', 'active' => 'vote.*'],
        ];
        $discordUrl = config('services.discord.invite_url', '#');
        $wikiUrl = config('services.wiki.wiki_url', '#');
    @endphp

    <div class="rf-topbar">
        <div class="rf-wrap">
            <div class="rf-topbar-tag">Aragon Reforged <span>&middot; Old School RuneScape private server</span></div>
            <div class="rf-topbar-links">
                @if (!config('wiki.public') && auth()->user()?->canEditWiki())
                    <a href="{{ route('wiki.index') }}"><i class="fas fa-lock"></i> Wiki (preview)</a>
                @endif
                <a href="{{ $wikiUrl }}" target="_blank" rel="noopener"><i class="fas fa-book-open"></i> Wiki</a>
                <a href="{{ $discordUrl }}" target="_blank" rel="noopener"><i class="fab fa-discord"></i> Discord</a>
            </div>
        </div>
    </div>

    <header class="rf-header">
        <div class="rf-wrap rf-nav">
            <a href="{{ route('home') }}" class="rf-brand" aria-label="Aragon Reforged home">
                <img src="{{ asset('assets/reforged/emblem.png') }}" alt="" width="46" height="46">
                <span class="rf-brand-text">
                    <span class="rf-brand-word">ARAGON</span>
                    <span class="rf-brand-sub">REFORGED</span>
                </span>
            </a>

            <button class="rf-burger" id="rfBurger" aria-label="Open menu" aria-expanded="false" aria-controls="rfMenu"><i class="fas fa-bars"></i></button>

            <ul class="rf-menu" id="rfMenu">
                @foreach ($rfNav as $item)
                    <li><a href="{{ route($item['route']) }}" class="{{ request()->routeIs($item['active']) ? 'is-active' : '' }}">{{ $item['label'] }}</a></li>
                @endforeach
                <li class="rf-menu-cta"><a href="{{ route('play') }}" class="rf-btn rf-btn-primary" style="width:100%;">Play Now</a></li>
            </ul>

            <div class="rf-nav-cta">
                <a href="{{ route('play') }}" class="rf-btn rf-btn-primary"><i class="fas fa-play"></i> Play Now</a>
            </div>
        </div>
    </header>

    @yield('hero')

    <main class="container rf-main">
        @foreach (['success' => 'fa-check-circle', 'error' => 'fa-exclamation-circle', 'warning' => 'fa-exclamation-triangle', 'info' => 'fa-info-circle'] as $type => $icon)
            @if (session($type))
                <div class="rf-alert rf-alert-{{ $type }}" data-rf-flash><i class="fas {{ $icon }}"></i> {{ session($type) }}</div>
            @endif
        @endforeach

        @yield('content')
    </main>

    <footer class="rf-footer">
        <div class="rf-wrap">
            <div class="rf-footer-grid">
                <div class="rf-footer-brand">
                    <img src="{{ asset('assets/reforged/logo.png') }}" alt="Aragon Reforged" width="150">
                    <p>An Old School RuneScape private server, reforged. Custom content, regular updates and a community that stays.</p>
                </div>
                <div>
                    <h4>Play</h4>
                    <ul class="rf-footer-links">
                        <li><a href="{{ route('play') }}">Download &amp; Play</a></li>
                        <li><a href="{{ route('updates') }}">News &amp; Updates</a></li>
                    </ul>
                </div>
                <div>
                    <h4>Community</h4>
                    <ul class="rf-footer-links">
                        <li><a href="{{ $discordUrl }}" target="_blank" rel="noopener"><i class="fab fa-discord"></i> Discord</a></li>
                        <li><a href="{{ $wikiUrl }}" target="_blank" rel="noopener"><i class="fas fa-book-open"></i> Wiki</a></li>
                        <li><a href="{{ route('vote.index') }}">Vote</a></li>
                        <li><a href="{{ route('vote.stats') }}">Vote Hiscores</a></li>
                    </ul>
                </div>
                <div>
                    <h4>Store &amp; Support</h4>
                    <ul class="rf-footer-links">
                        <li><a href="{{ route('store.index') }}">Store</a></li>
                        <li><a href="{{ route('store.terms') }}">Store Terms</a></li>
                        <li><a href="mailto:support@aragon-rsps.com">Contact Us</a></li>
                    </ul>
                </div>
            </div>
            <div class="rf-footer-bottom">
                <span>&copy; {{ date('Y') }} Aragon Reforged. All rights reserved.</span>
                <span>Aragon is not affiliated with Jagex Ltd. RuneScape is a trademark of Jagex Ltd.</span>
            </div>
        </div>
    </footer>

    <script>
        (function () {
            var burger = document.getElementById('rfBurger');
            var menu = document.getElementById('rfMenu');
            burger.addEventListener('click', function () {
                var open = menu.classList.toggle('is-open');
                burger.setAttribute('aria-expanded', open ? 'true' : 'false');
            });

            setTimeout(function () {
                document.querySelectorAll('[data-rf-flash], main > .alert').forEach(function (el) {
                    el.style.opacity = '0';
                    setTimeout(function () { el.remove(); }, 300);
                });
            }, 5000);
        })();
    </script>

    @stack('scripts')
</body>
</html>
