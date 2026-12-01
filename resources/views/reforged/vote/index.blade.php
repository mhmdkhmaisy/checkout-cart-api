@extends('layouts.public')

{{-- Aragon Reforged vote page. Same behaviour as vote/index.blade.php: username stored via POST /vote/set-username
     (session vote_username), per-site status from GET /vote/user-votes (refreshed every 30s), voting via
     POST /vote/{site} which opens the toplist in a new tab. 12-hour cooldown per site from the toplist's confirmed vote (server side); a click alone only shows "waiting". --}}

@section('title', 'Vote - Aragon Reforged')
@section('description', 'Vote for Aragon Reforged on the top RSPS lists every 12 hours and earn in-game rewards.')

@php
    $voteUser = session('vote_username');
    $totalVotes = \App\Models\Vote::whereNotNull('callback_date')->count();
    $todayVotes = \App\Models\Vote::whereNotNull('callback_date')->whereDate('callback_date', today())->count();
    $activeSites = \App\Models\VoteSite::where('active', true)->count();
    $topMonth = \App\Models\Vote::select('username', \Illuminate\Support\Facades\DB::raw('COUNT(*) as votes'))
        ->whereNotNull('callback_date')
        ->where('callback_date', '>=', now()->startOfMonth())
        ->groupBy('username')
        ->orderByDesc('votes')
        ->limit(5)
        ->get();
    $monogram = function (string $title): string {
        $words = preg_split('/[\s\-_]+|(?<=[a-z0-9])(?=[A-Z])/', trim($title), -1, PREG_SPLIT_NO_EMPTY);
        $letters = count($words) > 1 ? $words[0][0] . $words[1][0] : substr($title, 0, 2);
        return strtoupper($letters);
    };
@endphp

@section('hero')
<section class="rf-pagehead">
    <div class="rf-wrap rf-pagehead-grid">
        <div>
            <div class="rf-pagehead-kicker">Earn in-game rewards</div>
            <h1>Vote for Aragon</h1>
            <p>Vote on every toplist once every 12 hours. Each vote helps new players find Aragon and earns you rewards in-game.</p>
        </div>
        <div class="rf-statbar">
            <div class="rf-stat"><b>{{ number_format($totalVotes) }}</b><small>Total votes</small></div>
            <div class="rf-stat"><b>{{ number_format($todayVotes) }}</b><small>Today</small></div>
            <div class="rf-stat"><b>{{ $activeSites }}</b><small>Toplists</small></div>
        </div>
    </div>
</section>
@endsection

@section('content')
<div class="rf-vote-layout">
    <div>
        {{-- Username --}}
        <section class="rf-panel rf-vote-user" aria-label="Your username">
            <span class="rf-slot"><img src="{{ asset('assets/items/6503.png') }}" alt="" width="32" height="32"></span>
            <div class="rf-vote-user-main">
                <div id="username-form" style="{{ $voteUser ? 'display: none;' : '' }}">
                    <label class="rf-vote-user-label" for="username">Enter your username to vote</label>
                    <div class="rf-vote-form">
                        <input type="text" id="username" class="rf-input" placeholder="Your in-game username" maxlength="15" pattern="[A-Za-z0-9_ ]+" value="{{ $voteUser }}" autocomplete="off">
                        <button type="button" onclick="setUsername()" class="rf-btn rf-btn-primary"><i class="fas fa-check"></i> Set username</button>
                    </div>
                    <div id="username-error" class="rf-field-error" style="display: none;"></div>
                    <div id="username-success" class="rf-field-ok" style="display: none;"></div>
                </div>

                <div id="username-display" style="{{ $voteUser ? '' : 'display: none;' }}">
                    <div class="rf-vote-user-label">Voting as</div>
                    <div class="rf-vote-user-name" id="current-username">{{ $voteUser }}</div>
                </div>
            </div>
            <button type="button" id="change-username-btn" onclick="changeUsername()" class="rf-btn rf-btn-steel rf-btn-sm" style="{{ $voteUser ? '' : 'display: none;' }}"><i class="fas fa-pen"></i> Change</button>
        </section>

        {{-- Vote sites --}}
        <div class="rf-heading">
            <h2>Toplists</h2>
            <span class="rf-heading-line"></span>
        </div>

        <div class="rf-locked-note" id="vote-locked" style="{{ $voteUser ? 'display: none;' : '' }}"><i class="fas fa-lock"></i> Set your username above to unlock voting.</div>

        <div class="rf-vote-progress" id="vote-progress" style="display: none;">
            <div class="rf-xp-bar"><div class="rf-xp-fill" id="vote-progress-fill" style="width: 0%;"></div></div>
            <span id="vote-progress-text">0 / {{ $sites->count() }} voted</span>
        </div>

        <div class="rf-sites" id="vote-sites">
            @forelse ($sites as $site)
                <article class="rf-panel rf-site" id="site-card-{{ $site->id }}">
                    <div class="rf-site-top">
                        <span class="rf-monogram">{{ $monogram($site->title) }}</span>
                        <div>
                            <h3>{{ $site->title }}</h3>
                            <div class="rf-site-status" id="site-status-{{ $site->id }}">
                                @if ($voteUser)
                                    <i class="fas fa-spinner fa-spin"></i> Loading...
                                @else
                                    <i class="fas fa-lock"></i> Locked
                                @endif
                            </div>
                        </div>
                    </div>
                    <button type="button" id="vote-btn-{{ $site->id }}" onclick="vote({{ $site->id }})" class="rf-btn rf-btn-steel" disabled>
                        <i class="fas fa-check-to-slot"></i> <span id="vote-text-{{ $site->id }}">Vote Now</span>
                    </button>
                </article>
            @empty
                <div class="rf-panel rf-empty"><i class="fas fa-list"></i>No toplists are active right now.</div>
            @endforelse
        </div>
    </div>

    <aside class="rf-home-side">
        <section class="rf-panel" aria-labelledby="rf-vote-how">
            <div class="rf-panel-head"><h2 class="rf-panel-title" id="rf-vote-how"><i class="fas fa-scroll"></i> How it works</h2></div>
            <div class="rf-panel-body">
                <ol class="rf-howto">
                    <li><span><b>Set your username</b>Use your in-game name so your votes are tracked.</span></li>
                    <li><span><b>Vote on each toplist</b>Each opens in a new tab. Complete the vote there.</span></li>
                    <li><span><b>Get your rewards</b>Rewards are delivered in-game. Vote again after 12 hours.</span></li>
                </ol>
            </div>
        </section>

        <section class="rf-panel" aria-labelledby="rf-vote-top">
            <div class="rf-panel-head"><h2 class="rf-panel-title" id="rf-vote-top"><i class="fas fa-crown"></i> Top Voters</h2><span class="rf-tag">This month</span></div>
            @if ($topMonth->count())
                <table class="rf-hiscores">
                    <tbody>
                        @foreach ($topMonth as $voter)
                            <tr>
                                <td style="width: 48px;"><span class="rf-rank {{ $loop->iteration <= 3 ? 'rf-rank-' . $loop->iteration : '' }}">{{ $loop->iteration }}</span></td>
                                <td class="rf-voter">{{ $voter->username }}</td>
                                <td class="rf-votes">{{ number_format($voter->votes) }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            @else
                <div class="rf-empty"><i class="fas fa-crown"></i>No votes this month yet. Be the first.</div>
            @endif
            <div class="rf-panel-foot">
                <a href="{{ route('vote.stats') }}" class="rf-btn rf-btn-ghost rf-btn-sm"><i class="fas fa-chart-line"></i> Full statistics</a>
            </div>
        </section>
    </aside>
</div>
@endsection

@push('scripts')
<script>
let currentUsername = @json((string) $voteUser);
const voteCsrf = $('meta[name="csrf-token"]').attr('content');

$(document).ready(function () {
    if (currentUsername) {
        $('#current-username').text(currentUsername);
        loadVoteStatus();
    }
    $('#username').on('keypress', function (e) { if (e.which === 13) setUsername(); });
});

function setUsername() {
    const username = $('#username').val().trim();
    $('#username-error').hide();
    $('#username-success').hide();

    if (!username) { showError('Please enter your username'); return; }
    if (username.length < 1 || username.length > 15) { showError('Username must be between 1 and 15 characters'); return; }
    if (!/^[A-Za-z0-9_ ]+$/.test(username)) { showError('Username can only contain letters, numbers, underscores, and spaces'); return; }

    $.post('/vote/set-username', { username: username, _token: voteCsrf })
        .done(function (response) {
            if (response.success) {
                currentUsername = username;
                $('#current-username').text(username);
                $('#username-success').html('<i class="fas fa-check"></i> Username saved!').show();
                setTimeout(function () {
                    $('#username-form').hide();
                    $('#username-success').hide();
                    $('#username-display').show();
                    $('#change-username-btn').show();
                    $('#vote-locked').hide();
                    loadVoteStatus();
                }, 700);
            } else {
                showError(response.message || 'Failed to save username');
            }
        })
        .fail(function () { showError('An error occurred. Please try again.'); });
}

function changeUsername() {
    $('#username-display').hide();
    $('#change-username-btn').hide();
    $('#username-form').show();
    $('#vote-locked').show();
    $('#vote-progress').hide();
    lockSites();
    $('#username').focus();
}

function showError(message) {
    $('#username-error').html('<i class="fas fa-exclamation-circle"></i> ' + message).show();
}

function lockSites() {
    $('.rf-site').removeClass('is-ready is-waiting');
    $('[id^="site-status-"]').html('<i class="fas fa-lock"></i> Locked');
    $('[id^="vote-btn-"]').prop('disabled', true).removeClass('rf-btn-primary').addClass('rf-btn-steel');
    $('[id^="vote-text-"]').text('Vote Now');
}

function loadVoteStatus() {
    if (!currentUsername) return;

    $.get('/vote/user-votes', { username: currentUsername })
        .done(function (data) {
            let voted = 0;
            data.forEach(function (siteData) {
                const siteId = siteData.site.id;
                const card = $(`#site-card-${siteId}`);
                const status = $(`#site-status-${siteId}`);
                const button = $(`#vote-btn-${siteId}`);
                const text = $(`#vote-text-${siteId}`);

                if (siteData.can_vote && siteData.pending) {
                    // Clicked, toplist has not confirmed yet: the button stays usable
                    card.addClass('is-ready').removeClass('is-waiting');
                    if (!status.find('.vote-fallback-link').length) {
                        status.html('<span class="is-wait"><i class="fas fa-hourglass-half"></i> Waiting for the toplist to confirm</span>');
                    }
                    button.prop('disabled', false).removeClass('rf-btn-steel').addClass('rf-btn-primary');
                    text.text('Open Again');
                } else if (siteData.can_vote) {
                    card.addClass('is-ready').removeClass('is-waiting');
                    status.html('<span class="is-ok"><i class="fas fa-circle-check"></i> Ready to vote</span>');
                    button.prop('disabled', false).removeClass('rf-btn-steel').addClass('rf-btn-primary');
                    text.text('Vote Now');
                } else {
                    voted++;
                    card.addClass('is-waiting').removeClass('is-ready');
                    status.html(`<span class="is-wait"><i class="fas fa-clock"></i> Next vote ${$('<span>').text(siteData.time_remaining).html()}</span>`);
                    button.prop('disabled', true).removeClass('rf-btn-primary').addClass('rf-btn-steel');
                    text.text('Voted');
                }
            });

            const total = data.length || 1;
            $('#vote-progress').show();
            $('#vote-progress-fill').css('width', Math.round((voted / total) * 100) + '%');
            $('#vote-progress-text').text(voted + ' / ' + data.length + ' voted');
        })
        .fail(function () { console.error('Failed to load vote status'); });
}

function vote(siteId) {
    if (!currentUsername) { showError('Please set your username first'); return; }

    const button = $(`#vote-btn-${siteId}`);
    const text = $(`#vote-text-${siteId}`);
    button.prop('disabled', true);
    text.text('Processing...');

    // Open the tab now, while the click still counts, or popup blockers stop it
    const tab = openVoteTab();

    $.post(`/vote/${siteId}`, { username: currentUsername, _token: voteCsrf })
        .done(function (response) {
            if (response.success) {
                if (!sendVoteTab(tab, response.vote_url)) showVoteLink(siteId, response.vote_url);
                setTimeout(loadVoteStatus, 2000);
            } else {
                closeVoteTab(tab);
                alert(response.message);
                loadVoteStatus();
            }
        })
        .fail(function () {
            closeVoteTab(tab);
            alert('An error occurred. Please try again.');
            button.prop('disabled', false);
            text.text('Vote Now');
        });
}

function openVoteTab() {
    const tab = window.open('', '_blank');
    if (tab) {
        try { tab.document.title = 'Opening vote page...'; tab.document.body.innerHTML = '<p style="font-family: sans-serif;">Opening the vote page...</p>'; } catch (e) {}
    }
    return tab;
}

function sendVoteTab(tab, url) {
    if (!tab || tab.closed) return false;
    try {
        tab.opener = null; // the toplist page gets no handle on this page
        tab.location.href = url;
        return true;
    } catch (e) {
        return false;
    }
}

function closeVoteTab(tab) {
    if (tab && !tab.closed) tab.close();
}

// The browser blocked the new tab: give the player the link to click instead
function showVoteLink(siteId, url) {
    const link = $('<a target="_blank" rel="noopener" class="vote-fallback-link is-wait" style="text-decoration: underline;"></a>')
        .attr('href', url)
        .html('<i class="fas fa-up-right-from-square"></i> Tab blocked by your browser. Open the vote page');
    $(`#site-status-${siteId}`).empty().append(link);
}

setInterval(function () { if (currentUsername) loadVoteStatus(); }, 30000);
</script>
@endpush
