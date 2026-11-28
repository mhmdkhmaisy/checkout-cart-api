{{-- Live store sale banner, shared by store/index and reforged/store/index (docs/discounts-plan.md, section 5).
     Needs $sale (StoreSale|null), $quotes (product id => PriceQuote); optional $salePreview (owner preview of a sale). --}}
@if (!empty($sale))
    @php
        $theme = \App\Support\StoreThemes::forSale($sale);
        $upTo = collect($quotes ?? [])->filter(fn ($q) => $q->isDiscounted())->max(fn ($q) => $q->percentLabel()) ?? 0;
        $themeVars = '--sale-accent: ' . e($theme['accent']) . '; --sale-accent2: ' . e($theme['accent2']) . '; --sale-bg: ' . e($theme['bg']) . '; --sale-ink: ' . e($theme['ink']) . ';';
    @endphp
    <link rel="stylesheet" href="{{ asset('assets/store/sale-themes.css') }}?v={{ @filemtime(public_path('assets/store/sale-themes.css')) }}">
    <style>:root { {!! $themeVars !!} }</style>

    @if (!empty($salePreview))
        <div class="sale-preview-note">
            <i class="fas fa-eye"></i>
            <span><b>Owner preview</b> of "{{ $sale->name }}" ({{ ucfirst($sale->status) }}). Prices on this page show the sale; the basket and checkout still use the real prices.</span>
            <a href="{{ url()->current() }}">Leave preview</a>
        </div>
    @endif

    <section class="sale-banner sale-theme-{{ $theme['key'] }} {{ !empty($reforged) ? 'is-reforged' : '' }}"
             data-effect="{{ $theme['effect'] }}" aria-label="{{ $sale->name }}">
        <canvas class="sale-effect" aria-hidden="true"></canvas>
        <div class="sale-banner-body">
            <div class="sale-banner-icon"><i class="fas {{ $theme['icon'] }}"></i></div>
            <div class="sale-banner-text">
                <div class="sale-banner-kicker">{{ $sale->name }}</div>
                <h2 class="sale-banner-headline">{{ $theme['headline'] }}</h2>
                @if ($theme['subtitle'])
                    <p class="sale-banner-subtitle">{{ $theme['subtitle'] }}</p>
                @endif
            </div>
            @if ($upTo > 0)
                <div class="sale-banner-off"><small>Up to</small><b>{{ $upTo }}%</b><small>off</small></div>
            @endif
            @if ($sale->show_countdown)
                <div class="sale-countdown" data-ends="{{ $sale->ends_at->toIso8601String() }}" role="timer">
                    <small>Ends in</small>
                    <div class="sale-countdown-units">
                        <span><b data-unit="d">0</b><i>days</i></span>
                        <span><b data-unit="h">00</b><i>hrs</i></span>
                        <span><b data-unit="m">00</b><i>min</i></span>
                        <span><b data-unit="s">00</b><i>sec</i></span>
                    </div>
                </div>
            @endif
        </div>
    </section>
    <script src="{{ asset('assets/store/sale-effects.js') }}?v={{ @filemtime(public_path('assets/store/sale-effects.js')) }}" defer></script>
@endif
