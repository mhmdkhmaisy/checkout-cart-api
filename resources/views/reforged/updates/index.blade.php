@extends('layouts.public')

{{-- Aragon Reforged news list. Same data as updates/index.blade.php (HomeController@updates):
     $updates = published top-level updates, pinned first, newest first, paginated by 10. --}}

@section('title', 'News & Updates - Aragon Reforged')
@section('description', 'The latest news, patch notes and announcements from Aragon Reforged.')

@php
    $sprite = fn ($id) => asset('assets/items/' . $id . '.png');
    $excerpt = fn ($update, $limit = 160) => \Illuminate\Support\Str::limit(trim(preg_replace('/[*`#]+/', '', strip_tags(html_entity_decode($update->excerpt_or_generate)))), $limit);
    $feature = $updates->onFirstPage() ? $updates->first() : null;
    $list = $feature ? $updates->getCollection()->slice(1) : $updates->getCollection();
@endphp

@section('hero')
<section class="rf-pagehead">
    <div class="rf-wrap rf-pagehead-grid">
        <div>
            <div class="rf-pagehead-kicker">From the forge</div>
            <h1>News &amp; Updates</h1>
            <p>Patch notes and announcements. Client updates install automatically the next time you open the launcher.</p>
        </div>
        <a href="{{ config('services.discord.invite_url', '#') }}" target="_blank" rel="noopener" class="rf-btn rf-btn-steel"><i class="fab fa-discord"></i> Get news on Discord</a>
    </div>
</section>
@endsection

@section('content')
@if ($updates->count())
    @if ($feature)
        <article class="rf-panel rf-news-feature rf-news-feature-wide">
            <a href="{{ route('updates.show', $feature->slug) }}" class="rf-news-feature-art" @if ($feature->featured_image) style="background-image: linear-gradient(180deg, transparent 30%, rgba(10,10,14,0.95) 100%), url('{{ $feature->featured_image }}');" @endif aria-hidden="true" tabindex="-1">
                <div class="rf-news-feature-tags">
                    @if ($feature->is_pinned) <span class="rf-tag rf-tag-crimson"><i class="fas fa-thumbtack"></i> Pinned</span> @else <span class="rf-tag rf-tag-crimson"><i class="fas fa-fire"></i> Latest</span> @endif
                    @if ($feature->client_update) <span class="rf-tag rf-tag-gold"><i class="fas fa-download"></i> Client update</span> @endif
                </div>
                @unless ($feature->featured_image)
                    <img class="rf-watermark" src="{{ asset('assets/reforged/logo.png') }}" alt="" width="184" height="158">
                @endunless
            </a>
            <div class="rf-news-body">
                <div class="rf-news-meta">
                    @if ($feature->category) <span class="rf-tag">{{ $feature->category }}</span> @endif
                    <span><i class="far fa-clock"></i> {{ $feature->created_at->format('M j, Y') }}</span>
                    @if ($feature->author) <span><i class="far fa-user"></i> {{ $feature->author }}</span> @endif
                </div>
                <h2 class="rf-news-title"><a href="{{ route('updates.show', $feature->slug) }}">{{ $feature->title }}</a></h2>
                <p class="rf-news-excerpt">{{ $excerpt($feature, 240) }}</p>
                <a href="{{ route('updates.show', $feature->slug) }}" class="rf-btn rf-btn-primary rf-btn-sm">Read the update <i class="fas fa-arrow-right"></i></a>
            </div>
        </article>
    @endif

    @if ($list->count())
        <div class="rf-heading" @if ($feature) style="margin-top: 2.4rem;" @endif>
            <h2>{{ $updates->onFirstPage() ? 'More news' : 'News archive' }}</h2>
            <span class="rf-heading-line"></span>
            <span class="rf-heading-link" style="cursor: default;">Page {{ $updates->currentPage() }} of {{ $updates->lastPage() }}</span>
        </div>

        <div class="rf-newsgrid">
            @foreach ($list as $update)
                <a href="{{ route('updates.show', $update->slug) }}" class="rf-panel rf-newscard">
                    <span class="rf-newscard-art" @if ($update->featured_image) style="background-image: url('{{ $update->featured_image }}');" @endif>
                        @unless ($update->featured_image)
                            <span class="rf-slot"><img src="{{ $sprite($update->client_update ? 13691 : 11322) }}" alt="" width="32" height="32"></span>
                        @endunless
                        <span class="rf-newscard-tags">
                            @if ($update->is_pinned) <span class="rf-tag rf-tag-crimson"><i class="fas fa-thumbtack"></i> Pinned</span> @endif
                            @if ($update->client_update) <span class="rf-tag rf-tag-gold"><i class="fas fa-download"></i> Client</span> @endif
                        </span>
                    </span>
                    <span class="rf-newscard-body">
                        <span class="rf-newscard-meta">
                            @if ($update->category) <span>{{ $update->category }}</span> &middot; @endif
                            <time datetime="{{ $update->created_at->toIso8601String() }}">{{ $update->created_at->format('M j, Y') }}</time>
                        </span>
                        <h3>{{ $update->title }}</h3>
                        <p>{{ $excerpt($update, 130) }}</p>
                        <span class="rf-newscard-more">Read more <i class="fas fa-arrow-right"></i></span>
                    </span>
                </a>
            @endforeach
        </div>
    @endif

    @if ($updates->hasPages())
        <nav class="rf-pager" aria-label="News pages">
            @if ($updates->onFirstPage())
                <span class="rf-btn rf-btn-steel rf-btn-sm is-disabled" aria-disabled="true"><i class="fas fa-arrow-left"></i> Newer</span>
            @else
                <a href="{{ $updates->previousPageUrl() }}" class="rf-btn rf-btn-steel rf-btn-sm" rel="prev"><i class="fas fa-arrow-left"></i> Newer</a>
            @endif

            <span class="rf-pager-pages">
                @foreach ($updates->getUrlRange(max(1, $updates->currentPage() - 2), min($updates->lastPage(), $updates->currentPage() + 2)) as $page => $url)
                    @if ($page === $updates->currentPage())
                        <span class="rf-pager-page is-current" aria-current="page">{{ $page }}</span>
                    @else
                        <a href="{{ $url }}" class="rf-pager-page">{{ $page }}</a>
                    @endif
                @endforeach
            </span>

            @if ($updates->hasMorePages())
                <a href="{{ $updates->nextPageUrl() }}" class="rf-btn rf-btn-steel rf-btn-sm" rel="next">Older <i class="fas fa-arrow-right"></i></a>
            @else
                <span class="rf-btn rf-btn-steel rf-btn-sm is-disabled" aria-disabled="true">Older <i class="fas fa-arrow-right"></i></span>
            @endif
        </nav>
    @endif
@else
    <div class="rf-panel rf-empty"><i class="fas fa-scroll"></i>No news yet. Check back soon.</div>
@endif
@endsection
