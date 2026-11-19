@extends('layouts.public')

{{-- Aragon Reforged home. Same data as home.blade.php: $updates (latest 2), $events (passed but unused: events are hosted on Discord),
     $topVotersWeek / $topVotersMonth (username, votes). --}}

@section('title', 'Aragon Reforged - Old School RuneScape Private Server')
@section('description', 'Aragon Reforged: an Old School RuneScape private server rebuilt from the ground up. Custom content, regular updates and a community that stays.')

@php
    $latest = $updates->first();
    $weekVotes = (int) $topVotersWeek->sum('votes');
    $sprite = fn ($id) => asset('assets/items/' . $id . '.png');
    $excerpt = fn ($update) => \Illuminate\Support\Str::limit(trim(strip_tags(html_entity_decode($update->excerpt_or_generate))), 180);
@endphp

@section('hero')
<section class="rf-hero">
    <div class="rf-embers" aria-hidden="true">
        @for ($i = 0; $i < 22; $i++)
            <span style="left: {{ ($i * 37 + 11) % 100 }}%; animation-duration: {{ 6 + ($i * 7) % 7 }}s; animation-delay: {{ ($i * 1.3) % 8 }}s; --rf-drift: {{ (($i * 23) % 80) - 40 }}px;"></span>
        @endfor
    </div>

    <div class="rf-wrap rf-hero-inner">
        <img class="rf-hero-logo" src="{{ asset('assets/reforged/logo.png') }}" alt="Aragon Reforged" width="184" height="158">
        <div class="rf-hero-kicker">Old School RuneScape private server</div>
        <h1 class="rf-hero-title">The legend is reforged</h1>
        <p class="rf-hero-sub">Aragon rebuilt from the ground up: new content, new bosses and the same community you know.</p>

        <div class="rf-hero-actions">
            <a href="{{ route('play') }}" class="rf-btn rf-btn-primary rf-btn-lg"><i class="fas fa-play"></i> Play Now</a>
            <a href="{{ config('services.discord.invite_url', '#') }}" target="_blank" rel="noopener" class="rf-btn rf-btn-steel rf-btn-lg"><i class="fab fa-discord"></i> Join Discord</a>
        </div>

        <div class="rf-hero-facts">
            @if ($latest)
                <span><i class="fas fa-scroll"></i> Latest update: <strong>{{ \Illuminate\Support\Str::limit($latest->title, 40) }}</strong> &middot; {{ $latest->created_at->diffForHumans() }}</span>
            @endif
            <span><i class="fas fa-crown"></i> <strong>{{ number_format($weekVotes) }}</strong> votes this week</span>
        </div>
    </div>
</section>
@endsection

@section('content')
<nav class="rf-quick" aria-label="Quick links">
    @foreach ([
        ['url' => route('play'), 'label' => 'Play', 'sub' => 'Download the launcher', 'icon' => 'fa-play'],
        ['url' => route('store.index'), 'label' => 'Store', 'sub' => 'Support the server', 'icon' => 'fa-cart-shopping'],
        ['url' => route('vote.index'), 'label' => 'Vote', 'sub' => 'Earn in-game rewards', 'icon' => 'fa-check-to-slot'],
        ['url' => route('updates'), 'label' => 'News', 'sub' => 'Latest updates', 'icon' => 'fa-newspaper'],
        ['url' => config('services.wiki.wiki_url', '#'), 'label' => 'Wiki', 'sub' => 'Guides & drop tables', 'icon' => 'fa-book-open', 'external' => true],
    ] as $link)
        <a href="{{ $link['url'] }}" class="rf-panel rf-quick-item" @if (!empty($link['external'])) target="_blank" rel="noopener" @endif>
            <span class="rf-quick-icon" aria-hidden="true"><i class="fas {{ $link['icon'] }}"></i></span>
            <span>
                <span class="rf-quick-label">{{ $link['label'] }}</span>
                <span class="rf-quick-sub">{{ $link['sub'] }}</span>
            </span>
        </a>
    @endforeach
</nav>

<div class="rf-home-grid">
    {{-- News --}}
    <section aria-labelledby="rf-news-heading">
        <div class="rf-heading">
            <h2 id="rf-news-heading">Latest News</h2>
            <span class="rf-heading-line"></span>
            <a href="{{ route('updates') }}" class="rf-heading-link">All news <i class="fas fa-arrow-right"></i></a>
        </div>

        @if ($latest)
            <article class="rf-panel rf-news-feature">
                <div class="rf-news-feature-art" @if ($latest->featured_image) style="background-image: linear-gradient(180deg, transparent 30%, rgba(10,10,14,0.95) 100%), url('{{ $latest->featured_image }}');" @endif>
                    <div class="rf-news-feature-tags">
                        @if ($latest->is_pinned) <span class="rf-tag rf-tag-crimson"><i class="fas fa-thumbtack"></i> Pinned</span> @endif
                        @if ($latest->client_update) <span class="rf-tag rf-tag-gold"><i class="fas fa-download"></i> Client update</span> @endif
                        @if ($latest->category) <span class="rf-tag">{{ $latest->category }}</span> @endif
                    </div>
                    @unless ($latest->featured_image)
                        <img class="rf-watermark" src="{{ asset('assets/reforged/logo.png') }}" alt="" width="184" height="158">
                    @endunless
                </div>
                <div class="rf-news-body">
                    <div class="rf-news-meta">
                        <span><i class="far fa-clock"></i> {{ $latest->created_at->format('M j, Y') }}</span>
                        @if ($latest->author) <span><i class="far fa-user"></i> {{ $latest->author }}</span> @endif
                    </div>
                    <h3 class="rf-news-title"><a href="{{ route('updates.show', $latest->slug) }}">{{ $latest->title }}</a></h3>
                    <p class="rf-news-excerpt">{{ $excerpt($latest) }}</p>
                    <a href="{{ route('updates.show', $latest->slug) }}" class="rf-btn rf-btn-ghost rf-btn-sm">Read the update <i class="fas fa-arrow-right"></i></a>
                </div>
            </article>

            @if ($updates->count() > 1)
                <div class="rf-news-list">
                    @foreach ($updates->skip(1) as $update)
                        <a href="{{ route('updates.show', $update->slug) }}" class="rf-panel rf-news-row">
                            <span class="rf-slot"><img src="{{ $sprite($update->client_update ? 13691 : 11322) }}" alt="" width="32" height="32"></span>
                            <span>
                                <h3>{{ $update->title }}</h3>
                                <p>{{ $update->created_at->format('M j, Y') }} &middot; {{ $update->created_at->diffForHumans() }}</p>
                            </span>
                            <i class="fas fa-chevron-right rf-arrow"></i>
                        </a>
                    @endforeach
                </div>
            @endif
        @else
            <div class="rf-panel rf-empty"><i class="fas fa-scroll"></i>No news yet. Check back soon.</div>
        @endif
    </section>

    <aside class="rf-home-side">
        {{-- Vote hiscores --}}
        <section class="rf-panel" aria-labelledby="rf-hiscores-heading">
            <div class="rf-panel-head">
                <h2 class="rf-panel-title" id="rf-hiscores-heading"><i class="fas fa-crown"></i> Top Voters</h2>
                <div class="rf-tabs" role="tablist">
                    <button type="button" class="rf-tab is-active" role="tab" aria-selected="true" data-rf-tab="week">Week</button>
                    <button type="button" class="rf-tab" role="tab" aria-selected="false" data-rf-tab="month">Month</button>
                </div>
            </div>
            @foreach (['week' => $topVotersWeek, 'month' => $topVotersMonth] as $period => $voters)
                <div data-rf-panel="{{ $period }}" @if ($period !== 'week') hidden @endif>
                    @if ($voters->count())
                        <table class="rf-hiscores">
                            <tbody>
                                @foreach ($voters as $voter)
                                    <tr>
                                        <td style="width: 48px;"><span class="rf-rank {{ $loop->iteration <= 3 ? 'rf-rank-' . $loop->iteration : '' }}">{{ $loop->iteration }}</span></td>
                                        <td class="rf-voter">{{ $voter->username }}</td>
                                        <td class="rf-votes">{{ number_format($voter->votes) }}</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    @else
                        <div class="rf-empty"><i class="fas fa-crown"></i>No votes this {{ $period }} yet. Be the first.</div>
                    @endif
                </div>
            @endforeach
            <div class="rf-panel-foot">
                <a href="{{ route('vote.index') }}" class="rf-btn rf-btn-primary rf-btn-sm"><i class="fas fa-check-to-slot"></i> Vote now</a>
            </div>
        </section>

        {{-- Community (events are hosted on Discord) --}}
        <section class="rf-panel rf-community" aria-labelledby="rf-community-heading">
            <span class="rf-community-icon" aria-hidden="true"><i class="fab fa-discord"></i></span>
            <h2 class="rf-panel-title" id="rf-community-heading">Join the community</h2>
            <p>Events, giveaways and announcements happen on our Discord.</p>
            <a href="{{ config('services.discord.invite_url', '#') }}" target="_blank" rel="noopener" class="rf-btn rf-btn-steel rf-btn-sm"><i class="fab fa-discord"></i> Join Discord</a>
        </section>
    </aside>
</div>

<section class="rf-panel rf-cta">
    <h2>Your legend awaits</h2>
    <p>Download the launcher, create your account and step into Aragon Reforged.</p>
    <div class="rf-hero-actions">
        <a href="{{ route('play') }}" class="rf-btn rf-btn-primary rf-btn-lg"><i class="fas fa-play"></i> Play Now</a>
        <a href="{{ route('vote.index') }}" class="rf-btn rf-btn-steel rf-btn-lg"><i class="fas fa-check-to-slot"></i> Vote for rewards</a>
    </div>
</section>
@endsection

@push('scripts')
<script>
    document.querySelectorAll('[data-rf-tab]').forEach(function (tab) {
        tab.addEventListener('click', function () {
            var period = tab.getAttribute('data-rf-tab');
            document.querySelectorAll('[data-rf-tab]').forEach(function (t) {
                var on = t === tab;
                t.classList.toggle('is-active', on);
                t.setAttribute('aria-selected', on ? 'true' : 'false');
            });
            document.querySelectorAll('[data-rf-panel]').forEach(function (p) {
                p.hidden = p.getAttribute('data-rf-panel') !== period;
            });
        });
    });
</script>
@endpush
