@extends('layouts.public')

{{-- Aragon Reforged vote hiscores. Same data as vote/stats.blade.php (VoteController@stats):
     $stats (total_votes, today_votes, week_votes, this_month, active_sites), $siteStats (total_votes,
     completed_votes, today_votes), $topVoters (username, vote_count; this month, top 10), $recentVotes. --}}

@section('title', 'Vote Hiscores - Aragon Reforged')
@section('description', 'Top voters of the month and toplist statistics for Aragon Reforged.')

@php
    $podium = $topVoters->take(3)->values();
    $rest = $topVoters->slice(3)->values();
    $leaderVotes = max(1, (int) optional($topVoters->first())->vote_count);
    // Podium display order: 2nd, 1st, 3rd.
    $podiumOrder = collect([1, 0, 2])->filter(fn ($i) => isset($podium[$i]));
@endphp

@section('hero')
<section class="rf-pagehead">
    <div class="rf-wrap rf-pagehead-grid">
        <div>
            <div class="rf-pagehead-kicker">{{ now()->format('F Y') }}</div>
            <h1>Vote Hiscores</h1>
            <p>The most loyal voters of the month and how each toplist is doing. Every vote counts toward the ranking.</p>
        </div>
        <div class="rf-statbar rf-statbar-4">
            <div class="rf-stat"><b>{{ number_format($stats['total_votes']) }}</b><small>Total</small></div>
            <div class="rf-stat"><b>{{ number_format($stats['today_votes']) }}</b><small>Today</small></div>
            <div class="rf-stat"><b>{{ number_format($stats['week_votes']) }}</b><small>This week</small></div>
            <div class="rf-stat"><b>{{ number_format($stats['this_month']) }}</b><small>This month</small></div>
        </div>
    </div>
</section>
@endsection

@section('content')
<div class="rf-vote-layout">
    <div>
        <div class="rf-heading">
            <h2>Top Voters</h2>
            <span class="rf-heading-line"></span>
            <span class="rf-tag rf-tag-gold">This month</span>
        </div>

        @if ($topVoters->count())
            <div class="rf-podium">
                @foreach ($podiumOrder as $i)
                    @php $voter = $podium[$i]; @endphp
                    <div class="rf-panel rf-podium-place rf-podium-{{ $i + 1 }}">
                        @if ($i === 0) <i class="fas fa-crown rf-podium-crown" aria-hidden="true"></i> @endif
                        <span class="rf-rank rf-rank-{{ $i + 1 }}">{{ $i + 1 }}</span>
                        <div class="rf-podium-name">{{ $voter->username }}</div>
                        <div class="rf-podium-votes"><b>{{ number_format($voter->vote_count) }}</b> votes</div>
                        <div class="rf-podium-step" aria-hidden="true"></div>
                    </div>
                @endforeach
            </div>

            @if ($rest->count())
                <section class="rf-panel" aria-label="Ranks 4 to {{ $topVoters->count() }}">
                    <table class="rf-hiscores rf-hiscores-full">
                        <tbody>
                            @foreach ($rest as $voter)
                                <tr>
                                    <td style="width: 48px;"><span class="rf-rank">{{ $loop->iteration + 3 }}</span></td>
                                    <td class="rf-voter">{{ $voter->username }}</td>
                                    <td class="rf-hs-bar"><div class="rf-xp-bar"><div class="rf-xp-fill" style="width: {{ round($voter->vote_count / $leaderVotes * 100) }}%;"></div></div></td>
                                    <td class="rf-votes">{{ number_format($voter->vote_count) }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </section>
            @endif
        @else
            <div class="rf-panel rf-empty"><i class="fas fa-crown"></i>No voters this month yet. Be the first to claim the crown.</div>
        @endif

        <div class="rf-heading" style="margin-top: 2.2rem;">
            <h2>Toplists</h2>
            <span class="rf-heading-line"></span>
        </div>

        <section class="rf-panel rf-sitestats" aria-label="Toplist performance">
            <div class="rf-sitestats-row rf-sitestats-head">
                <span>Toplist</span><span>Total</span><span>Completed</span><span>Today</span><span>Success</span>
            </div>
            @forelse ($siteStats as $site)
                @php $successRate = $site->total_votes > 0 ? round(($site->completed_votes / $site->total_votes) * 100, 1) : 0; @endphp
                <div class="rf-sitestats-row">
                    <span class="rf-sitestats-name">
                        <b>{{ $site->title }}</b>
                        @if ($site->active)
                            <span class="rf-tag rf-tag-green">Active</span>
                        @else
                            <span class="rf-tag">Inactive</span>
                        @endif
                    </span>
                    <span data-label="Total">{{ number_format($site->total_votes) }}</span>
                    <span data-label="Completed" class="is-ok">{{ number_format($site->completed_votes) }}</span>
                    <span data-label="Today">{{ number_format($site->today_votes) }}</span>
                    <span data-label="Success" class="rf-sitestats-rate">
                        <span class="rf-xp-bar"><span class="rf-xp-fill" style="display: block; width: {{ $successRate }}%;"></span></span>
                        <b>{{ $successRate }}%</b>
                    </span>
                </div>
            @empty
                <div class="rf-empty"><i class="fas fa-list"></i>No toplists yet.</div>
            @endforelse
        </section>
    </div>

    <aside class="rf-home-side">
        <section class="rf-panel" aria-labelledby="rf-recent-votes">
            <div class="rf-panel-head"><h2 class="rf-panel-title" id="rf-recent-votes"><i class="fas fa-clock"></i> Recent Votes</h2></div>
            @forelse ($recentVotes as $vote)
                <div class="rf-recent">
                    <span class="rf-recent-icon"><i class="fas fa-check"></i></span>
                    <span class="rf-recent-main">
                        <b>{{ $vote->username }}</b>
                        <small>{{ optional($vote->site)->title ?? 'Toplist' }}</small>
                    </span>
                    <time datetime="{{ $vote->callback_date->toIso8601String() }}">{{ $vote->callback_date->diffForHumans(null, true) }}</time>
                </div>
            @empty
                <div class="rf-empty"><i class="fas fa-check-to-slot"></i>No recent votes.</div>
            @endforelse
        </section>

        <section class="rf-panel rf-cta rf-cta-side">
            <span class="rf-slot"><img src="{{ asset('assets/items/6503.png') }}" alt="" width="32" height="32"></span>
            <h2>Climb the ranks</h2>
            <p>Vote on every toplist every 12 hours to earn rewards and a place on the hiscores.</p>
            <a href="{{ route('vote.index') }}" class="rf-btn rf-btn-primary"><i class="fas fa-check-to-slot"></i> Vote now</a>
        </section>
    </aside>
</div>
@endsection
