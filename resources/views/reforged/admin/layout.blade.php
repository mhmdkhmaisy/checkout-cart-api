<!DOCTYPE html>
<html lang="en" class="dark">
<head>
    {{-- Aragon Reforged version of admin/layout. All 44 admin pages extend this name, so they keep working unchanged:
         same Tailwind CDN and colour names (dragon-* mapped to the Reforged palette), same helper classes
         (glass-effect, gradient-red, dragon-text-glow, nav-link), same sections (title, header, content) and
         `scripts` stack, Sortable in the head and jQuery before the scripts. The Reforged preview switch is at the
         bottom of the dashboard (admin/dashboard.blade.php); the preview bar's "Turn off" works on every page. --}}
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <meta name="robots" content="noindex, nofollow">
    <title>{{ trim(explode(' - ', html_entity_decode(trim($__env->yieldContent('title'))))[0]) ?: 'Admin' }} - Aragon Reforged Admin</title>
    <link rel="icon" type="image/png" href="{{ asset('assets/reforged/icon.png') }}">

    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Cinzel:wght@700;800;900&family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css" rel="stylesheet">

    <script src="https://cdn.tailwindcss.com"></script>
    <script>
        tailwind.config = {
            darkMode: 'class',
            theme: {
                extend: {
                    colors: {
                        // Same names as the current admin, Reforged values.
                        'dragon-black': '#0b0b0f',
                        'dragon-darker': '#07070a',
                        'dragon-surface': '#15151b',
                        'dragon-surface-light': '#1e1f27',
                        'dragon-red': '#c0142f',
                        'dragon-red-bright': '#e3243f',
                        'dragon-silver': '#e6e8ee',
                        'dragon-silver-dark': '#a3a7b3',
                        'dragon-border': '#2b2d36',
                        'dragon-gold': '#e2b65c'
                    },
                    fontFamily: {
                        sans: ['Inter', 'system-ui', 'sans-serif'],
                        display: ['Cinzel', 'Georgia', 'serif']
                    }
                }
            }
        }
    </script>
    <link rel="stylesheet" href="{{ asset('assets/reforged/reforged-admin.css') }}?v={{ @filemtime(public_path('assets/reforged/reforged-admin.css')) }}">
    <script src="https://cdn.jsdelivr.net/npm/sortablejs@1.15.0/Sortable.min.js"></script>
    @stack('styles')
</head>
<body class="rfa bg-dragon-black text-dragon-silver min-h-screen">
    @php
        $rfaNav = [
            ['key' => 'store', 'label' => 'Store', 'links' => [
                ['route' => 'admin.products.index', 'active' => ['admin.products.*'], 'icon' => 'fa-box', 'label' => 'Products'],
                ['route' => 'admin.categories.index', 'active' => ['admin.categories.*'], 'icon' => 'fa-tags', 'label' => 'Categories'],
                ['route' => 'admin.promotions.index', 'active' => ['admin.promotions.*'], 'icon' => 'fa-percent', 'label' => 'Promotions'],
                ['route' => 'admin.store-alerts.index', 'active' => ['admin.store-alerts.*'], 'icon' => 'fa-bell', 'label' => 'Store Alerts'],
            ]],
            ['key' => 'payment', 'label' => 'Payments', 'links' => [
                ['route' => 'admin.orders.index', 'active' => ['admin.orders.index', 'admin.orders.show'], 'icon' => 'fa-cart-shopping', 'label' => 'Orders'],
                ['route' => 'admin.orders.logs', 'active' => ['admin.orders.logs'], 'icon' => 'fa-list-ul', 'label' => 'Payment Logs'],
                ['route' => 'admin.account-storage.index', 'active' => ['admin.account-storage.*'], 'icon' => 'fa-box-archive', 'label' => 'Account Storage'],
                ['route' => 'admin.team-members.index', 'active' => ['admin.team-members.*', 'admin.payouts'], 'icon' => 'fa-users-gear', 'label' => 'Team & Payouts'],
            ]],
            ['key' => 'vote', 'label' => 'Voting', 'links' => [
                ['route' => 'admin.vote.index', 'active' => ['admin.vote.index', 'admin.vote.create', 'admin.vote.edit', 'admin.vote.show'], 'icon' => 'fa-check-to-slot', 'label' => 'Vote Sites'],
                ['route' => 'admin.vote.votes', 'active' => ['admin.vote.votes'], 'icon' => 'fa-clock-rotate-left', 'label' => 'Vote History'],
                ['route' => 'admin.vote.stats', 'active' => ['admin.vote.stats'], 'icon' => 'fa-chart-column', 'label' => 'Vote Statistics'],
                ['route' => 'vote.index', 'active' => [], 'icon' => 'fa-arrow-up-right-from-square', 'label' => 'Public Vote Page', 'external' => true],
            ]],
            ['key' => 'client', 'label' => 'Client', 'links' => [
                ['route' => 'admin.clients.index', 'active' => ['admin.clients.*'], 'icon' => 'fa-download', 'label' => 'Launchers'],
                ['route' => 'admin.cache.index', 'active' => ['admin.cache.*'], 'icon' => 'fa-hard-drive', 'label' => 'Cache & Patches'],
            ]],
            ['key' => 'content', 'label' => 'Content', 'links' => [
                ['route' => 'admin.updates.index', 'active' => ['admin.updates.*'], 'icon' => 'fa-newspaper', 'label' => 'News & Updates'],
                ['route' => 'admin.wiki.imports.index', 'active' => ['admin.wiki.imports.*'], 'icon' => 'fa-book-open', 'label' => 'Wiki Data'],
                ['route' => 'admin.wiki.editors.index', 'active' => ['admin.wiki.editors.*'], 'icon' => 'fa-user-pen', 'label' => 'Wiki Editors'],
                ['route' => 'wiki.index', 'active' => [], 'icon' => 'fa-arrow-up-right-from-square', 'label' => 'Wiki (preview)', 'external' => true],
                ['route' => 'admin.events.index', 'active' => ['admin.events.*'], 'icon' => 'fa-calendar-days', 'label' => 'Events'],
                ['route' => 'admin.referrals.index', 'active' => ['admin.referrals.*'], 'icon' => 'fa-link', 'label' => 'Referral Links'],
            ]],
            ['key' => 'system', 'label' => 'System', 'links' => [
                ['route' => 'admin.performance.index', 'active' => ['admin.performance.*'], 'icon' => 'fa-gauge-high', 'label' => 'Performance'],
                ['route' => 'admin.api-docs', 'active' => ['admin.api-docs'], 'icon' => 'fa-code', 'label' => 'API Docs'],
            ]],
        ];
        // Header: the page's `header`, else `page-title`, else the first part of its `title` ("Orders - Aragon RSPS Admin").
        $rfaPageTitle = trim(explode(' - ', html_entity_decode(trim($__env->yieldContent('title'))))[0]);
        $rfaTitle = trim($__env->yieldContent('header')) ?: (trim($__env->yieldContent('page-title')) ?: (e($rfaPageTitle) ?: 'Dashboard'));
        $rfaDescription = trim($__env->yieldContent('page-description'));
    @endphp

    <div class="rfa-shell">
        {{-- Sidebar --}}
        <aside class="rfa-sidebar" id="rfaSidebar" aria-label="Admin navigation">
            <a href="{{ route('admin.dashboard') }}" class="rfa-brand">
                <img src="{{ asset('assets/reforged/emblem.png') }}" alt="" width="40" height="40">
                <span>
                    <span class="rfa-brand-word">ARAGON</span>
                    <span class="rfa-brand-sub">Admin</span>
                </span>
            </a>

            <nav class="rfa-nav">
                <a href="{{ route('admin.dashboard') }}" class="nav-link rfa-link {{ request()->routeIs('admin.dashboard') ? 'active' : '' }}">
                    <i class="fas fa-gauge"></i> Dashboard
                </a>

                @foreach ($rfaNav as $group)
                    <div class="rfa-group">
                        <button type="button" class="sidebar-section-header rfa-group-head" onclick="toggleSection('{{ $group['key'] }}')" aria-expanded="true" aria-controls="section-{{ $group['key'] }}">
                            <span>{{ $group['label'] }}</span>
                            <i class="fas fa-chevron-down sidebar-section-arrow" id="arrow-{{ $group['key'] }}"></i>
                        </button>
                        <div id="section-{{ $group['key'] }}" class="sidebar-section" style="max-height: 500px;">
                            @foreach ($group['links'] as $link)
                                <a href="{{ route($link['route']) }}"
                                   class="nav-link rfa-link {{ $link['active'] && request()->routeIs(...$link['active']) ? 'active' : '' }}"
                                   @if (!empty($link['external'])) target="_blank" rel="noopener" @endif>
                                    <i class="fas {{ $link['icon'] }}"></i> {{ $link['label'] }}
                                </a>
                            @endforeach
                        </div>
                    </div>
                @endforeach
            </nav>

            <div class="rfa-user">
                <span class="rfa-avatar"><i class="fas fa-user"></i></span>
                <span class="rfa-user-main">
                    <b>{{ auth()->user()->username }}</b>
                    <small>Owner</small>
                </span>
                <form method="POST" action="{{ route('logout') }}">
                    @csrf
                    <button type="submit" class="rfa-icon-btn" title="Log out" aria-label="Log out"><i class="fas fa-right-from-bracket"></i></button>
                </form>
            </div>
        </aside>
        <div class="rfa-scrim" id="rfaScrim" hidden></div>

        {{-- Main --}}
        <div class="rfa-main">
            @include('components.reforged-preview-bar')

            <header class="rfa-header">
                <button type="button" class="rfa-icon-btn rfa-burger" id="rfaBurger" aria-label="Open menu" aria-expanded="false" aria-controls="rfaSidebar"><i class="fas fa-bars"></i></button>
                <div class="rfa-title">
                    <h1>{!! $rfaTitle !!}</h1>
                    @if ($rfaDescription) <p>{!! $rfaDescription !!}</p> @endif
                </div>
                <div class="rfa-actions">
                    <a href="{{ route('home') }}" target="_blank" rel="noopener" class="rfa-action" title="Open the website"><i class="fas fa-globe"></i><span>View site</span></a>
                    <a href="{{ route('vote.index') }}" class="rfa-action" title="Open the vote page"><i class="fas fa-check-to-slot"></i><span>Vote page</span></a>
                    <span class="rfa-clock" title="Server time">{{ now()->format('M j, Y g:i A') }}</span>
                </div>
            </header>

            <main class="rfa-content">
                @if (session('success'))
                    <div class="rfa-flash rfa-flash-success"><i class="fas fa-circle-check"></i> {{ session('success') }}</div>
                @endif
                @if (session('error'))
                    <div class="rfa-flash rfa-flash-error"><i class="fas fa-circle-exclamation"></i> {{ session('error') }}</div>
                @endif
                @if (session('info'))
                    <div class="rfa-flash rfa-flash-info"><i class="fas fa-circle-info"></i> {{ session('info') }}</div>
                @endif

                @yield('content')
            </main>
        </div>
    </div>

    <script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
    <script>
        // Same behaviour as the current admin: collapse a sidebar group.
        function toggleSection(sectionId) {
            const section = document.getElementById('section-' + sectionId);
            const arrow = document.getElementById('arrow-' + sectionId);
            const head = arrow.closest('button');
            const collapse = !section.classList.contains('collapsed');
            section.classList.toggle('collapsed', collapse);
            section.style.maxHeight = collapse ? '0' : '500px';
            arrow.classList.toggle('rotated', collapse);
            if (head) head.setAttribute('aria-expanded', collapse ? 'false' : 'true');
        }

        (function () {
            const sidebar = document.getElementById('rfaSidebar');
            const scrim = document.getElementById('rfaScrim');
            const burger = document.getElementById('rfaBurger');
            function setOpen(open) {
                sidebar.classList.toggle('is-open', open);
                scrim.hidden = !open;
                burger.setAttribute('aria-expanded', open ? 'true' : 'false');
            }
            burger.addEventListener('click', function () { setOpen(!sidebar.classList.contains('is-open')); });
            scrim.addEventListener('click', function () { setOpen(false); });
            document.addEventListener('keydown', function (e) { if (e.key === 'Escape') setOpen(false); });
        })();
    </script>
    @stack('scripts')
</body>
</html>
