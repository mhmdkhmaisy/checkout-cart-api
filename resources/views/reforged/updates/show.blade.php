@extends('layouts.public')

{{-- Aragon Reforged news article. Same data as updates/show.blade.php (HomeController@showUpdate):
     $update with hotfixes. Content is rendered by UpdateRenderer, as on the current page. --}}

@section('title', $update->title . ' - Aragon Reforged')
@section('description', \Illuminate\Support\Str::limit(strip_tags(\App\Helpers\UpdateRenderer::render($update->content)), 160))

@php
    $moreNews = \App\Models\Update::where('is_published', true)
        ->whereNull('attached_to_update_id')
        ->where('id', '!=', $update->id)
        ->latest()
        ->take(4)
        ->get();
    $sprite = fn ($id) => asset('assets/items/' . $id . '.png');
@endphp

@push('styles')
    {{-- UpdateRenderer's osrs_header block uses Press Start 2P (loaded by the current layout on every page). --}}
    <link href="https://fonts.googleapis.com/css2?family=Press+Start+2P&display=swap" rel="stylesheet">
@endpush

@section('hero')
<section class="rf-pagehead rf-articlehead" @if ($update->featured_image) style="--rf-article-image: url('{{ $update->featured_image }}');" @endif>
    <div class="rf-wrap">
        <nav class="rf-crumbs" aria-label="Breadcrumb">
            <a href="{{ route('home') }}">Home</a> <i class="fas fa-chevron-right"></i>
            <a href="{{ route('updates') }}">News</a>
            @if ($update->category) <i class="fas fa-chevron-right"></i> <span>{{ $update->category }}</span> @endif
        </nav>
        <div class="rf-article-tags">
            @if ($update->is_pinned) <span class="rf-tag rf-tag-crimson"><i class="fas fa-thumbtack"></i> Pinned</span> @endif
            @if ($update->client_update) <span class="rf-tag rf-tag-gold"><i class="fas fa-download"></i> Client update</span> @endif
            @if ($update->hotfixes && $update->hotfixes->count()) <span class="rf-tag rf-tag-blue"><i class="fas fa-wrench"></i> {{ $update->hotfixes->count() }} {{ \Illuminate\Support\Str::plural('hotfix', $update->hotfixes->count()) }}</span> @endif
        </div>
        <h1>{{ $update->title }}</h1>
        <div class="rf-article-meta">
            <span><i class="far fa-calendar"></i> <time datetime="{{ $update->created_at->toIso8601String() }}">{{ $update->created_at->format('F j, Y \a\t g:i A') }}</time></span>
            <span><i class="far fa-clock"></i> {{ $update->created_at->diffForHumans() }}</span>
            @if ($update->author) <span><i class="far fa-user"></i> {{ $update->author }}</span> @endif
        </div>
    </div>
</section>
@endsection

@section('content')
<div class="rf-vote-layout rf-article-layout">
    <div>
        <article class="rf-panel rf-article">
            <div class="rf-prose">
                {!! \App\Helpers\UpdateRenderer::render($update->content) !!}
            </div>

            @if ($update->client_update)
                <div class="rf-client-note">
                    <span class="rf-slot"><img src="{{ $sprite(13691) }}" alt="" width="32" height="32"></span>
                    <div>
                        <h3>Client update required</h3>
                        <p>Restart your launcher and it will download the latest version automatically.</p>
                    </div>
                    <a href="{{ route('play') }}" class="rf-btn rf-btn-primary rf-btn-sm"><i class="fas fa-download"></i> Download launcher</a>
                </div>
            @endif
        </article>

        @if ($update->hotfixes && $update->hotfixes->count())
            @foreach ($update->hotfixes as $hotfix)
                <article class="rf-panel rf-article rf-hotfix">
                    <div class="rf-hotfix-head">
                        <span class="rf-tag rf-tag-blue"><i class="fas fa-wrench"></i> Hotfix</span>
                        <h2>{{ $hotfix->title }}</h2>
                        <span class="rf-hotfix-date">{{ $hotfix->created_at->format('M j, Y g:i A') }} &middot; {{ $hotfix->created_at->diffForHumans() }}</span>
                    </div>
                    <div class="rf-prose">
                        {!! \App\Helpers\UpdateRenderer::render($hotfix->content) !!}
                    </div>
                </article>
            @endforeach
        @endif

        <a href="{{ route('updates') }}" class="rf-btn rf-btn-steel rf-article-back"><i class="fas fa-arrow-left"></i> Back to all news</a>
    </div>

    <aside class="rf-home-side">
        <section class="rf-panel" aria-labelledby="rf-more-news">
            <div class="rf-panel-head">
                <h2 class="rf-panel-title" id="rf-more-news"><i class="fas fa-scroll"></i> More news</h2>
                <a href="{{ route('updates') }}" class="rf-heading-link">All <i class="fas fa-arrow-right"></i></a>
            </div>
            @forelse ($moreNews as $item)
                <a href="{{ route('updates.show', $item->slug) }}" class="rf-morenews">
                    <span class="rf-slot"><img src="{{ $sprite($item->client_update ? 13691 : 11322) }}" alt="" width="32" height="32"></span>
                    <span>
                        <b>{{ $item->title }}</b>
                        <small>{{ $item->created_at->format('M j, Y') }}</small>
                    </span>
                </a>
            @empty
                <div class="rf-empty"><i class="fas fa-scroll"></i>No other news yet.</div>
            @endforelse
        </section>

        <section class="rf-panel rf-cta rf-cta-side">
            <span class="rf-slot"><img src="{{ $sprite(21003) }}" alt="" width="32" height="32"></span>
            <h2>Ready to play?</h2>
            <p>Download the launcher and see the update in game.</p>
            <a href="{{ route('play') }}" class="rf-btn rf-btn-primary"><i class="fas fa-play"></i> Play now</a>
        </section>
    </aside>
</div>
@endsection
