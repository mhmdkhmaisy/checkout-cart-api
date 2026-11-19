@extends('layouts.public')

{{-- Aragon Reforged play page. Same data as play.blade.php: $clients = Client::getLatestClients() keyed by os
     (windows, minimal, standalone); downloads go to $client->download_url (route client.download). --}}

@section('title', 'Play - Aragon Reforged')
@section('description', 'Download the Aragon Reforged launcher for Windows, or play with the JAR launchers. Free and ready in minutes.')

@php
    $windowsClient = $clients->get('windows');
    $alternatives = [
        ['os' => 'minimal', 'client' => $clients->get('minimal'), 'title' => 'Minimal Jar Launcher', 'sub' => 'Lightweight launcher for any OS', 'icon' => 'fa-feather-alt', 'note' => 'Requires Java 11+'],
        ['os' => 'standalone', 'client' => $clients->get('standalone'), 'title' => 'Standalone JAR', 'sub' => 'The client on its own, no launcher', 'icon' => 'fa-mug-hot', 'note' => null],
    ];
    $discordUrl = config('services.discord.invite_url', '#');
@endphp

@section('hero')
<section class="rf-pagehead rf-playhead">
    <div class="rf-embers" aria-hidden="true">
        @for ($i = 0; $i < 14; $i++)
            <span style="left: {{ ($i * 41 + 7) % 100 }}%; animation-duration: {{ 6 + ($i * 5) % 7 }}s; animation-delay: {{ ($i * 1.7) % 8 }}s; --rf-drift: {{ (($i * 29) % 80) - 40 }}px;"></span>
        @endfor
    </div>
    <div class="rf-wrap rf-play-grid">
        <div>
            <div class="rf-pagehead-kicker">Free to play</div>
            <h1>Enter Aragon</h1>
            <p>Download the launcher, create your account in game and start your legend. Updates install automatically every time you launch.</p>
            <ul class="rf-play-points">
                <li><i class="fas fa-cube"></i> Java bundled, nothing else to install</li>
                <li><i class="fas fa-rotate"></i> Automatic game updates</li>
                <li><i class="fas fa-shield-halved"></i> Free and safe to download</li>
            </ul>
        </div>

        @if ($windowsClient && $windowsClient->enabled)
            <div class="rf-panel rf-download">
                <span class="rf-tag rf-tag-green rf-download-flag"><i class="fas fa-star"></i> Recommended</span>
                <i class="fab fa-windows rf-download-os" aria-hidden="true"></i>
                <h2>Windows Launcher</h2>
                <div class="rf-download-meta">
                    <span><i class="fas fa-tag"></i> v{{ $windowsClient->version }}</span>
                    <span><i class="fas fa-file-arrow-down"></i> {{ $windowsClient->formatted_size }}</span>
                    <span><i class="far fa-clock"></i> {{ $windowsClient->created_at->format('M j, Y') }}</span>
                </div>
                <a href="{{ $windowsClient->download_url }}" class="rf-btn rf-btn-primary rf-btn-lg rf-download-btn" onclick="trackDownload('windows', @js($windowsClient->version))">
                    <i class="fas fa-download"></i> Download for Windows
                </a>
                <p class="rf-download-note">Windows 10 or newer &middot; Java runtime included</p>
            </div>
        @else
            <div class="rf-panel rf-download is-off">
                <i class="fab fa-windows rf-download-os" aria-hidden="true"></i>
                <h2>Windows Launcher</h2>
                <p class="rf-download-note">Coming soon.</p>
                <button type="button" class="rf-btn rf-btn-steel rf-btn-lg rf-download-btn" disabled><i class="fas fa-clock"></i> Not available yet</button>
            </div>
        @endif
    </div>
</section>
@endsection

@section('content')
<div class="rf-heading">
    <h2>Other ways to play</h2>
    <span class="rf-heading-line"></span>
</div>

<div class="rf-alt-grid">
    @foreach ($alternatives as $alt)
        @php $available = $alt['client'] && $alt['client']->enabled; @endphp
        <article class="rf-panel rf-alt {{ $available ? '' : 'is-off' }}">
            <span class="rf-alt-icon"><i class="fas {{ $alt['icon'] }}"></i></span>
            <div class="rf-alt-main">
                <h3>{{ $alt['title'] }}</h3>
                <p>{{ $alt['sub'] }}</p>
                <div class="rf-alt-meta">
                    @if ($available)
                        <span>v{{ $alt['client']->version }}</span><span>{{ $alt['client']->formatted_size }}</span>
                    @else
                        <span>Coming soon</span>
                    @endif
                    @if ($alt['note']) <span class="rf-alt-java"><i class="fab fa-java"></i> {{ $alt['note'] }}</span> @endif
                </div>
            </div>
            @if ($available)
                <a href="{{ $alt['client']->download_url }}" class="rf-btn rf-btn-steel" onclick="trackDownload(@js($alt['os']), @js($alt['client']->version))"><i class="fas fa-download"></i> Download</a>
            @else
                <button type="button" class="rf-btn rf-btn-steel" disabled><i class="fas fa-clock"></i> Not available</button>
            @endif
        </article>
    @endforeach
</div>

<div class="rf-heading" style="margin-top: 2.6rem;">
    <h2>Quick start</h2>
    <span class="rf-heading-line"></span>
</div>

<ol class="rf-quickstart">
    <li class="rf-panel">
        <span class="rf-slot"><img src="{{ asset('assets/items/13691.png') }}" alt="" width="32" height="32"></span>
        <span class="rf-quickstart-step">Step 1</span>
        <h3>Download</h3>
        <p>Grab the launcher for your platform above.</p>
    </li>
    <li class="rf-panel">
        <span class="rf-slot"><img src="{{ asset('assets/items/10946.png') }}" alt="" width="32" height="32"></span>
        <span class="rf-quickstart-step">Step 2</span>
        <h3>Install</h3>
        <p>Run the installer and follow the prompts.</p>
    </li>
    <li class="rf-panel">
        <span class="rf-slot"><img src="{{ asset('assets/items/21003.png') }}" alt="" width="32" height="32"></span>
        <span class="rf-quickstart-step">Step 3</span>
        <h3>Play</h3>
        <p>Launch the game and create your account to begin.</p>
    </li>
</ol>

<section class="rf-panel rf-cta">
    <h2>Need a hand?</h2>
    <p>Stuck installing or can't log in? The community and staff on Discord can help.</p>
    <div class="rf-hero-actions">
        <a href="{{ $discordUrl }}" target="_blank" rel="noopener" class="rf-btn rf-btn-primary"><i class="fab fa-discord"></i> Join Discord</a>
        <a href="{{ route('vote.index') }}" class="rf-btn rf-btn-steel"><i class="fas fa-check-to-slot"></i> Vote for us</a>
        <a href="mailto:support@aragon-rsps.com" class="rf-btn rf-btn-steel"><i class="fas fa-envelope"></i> Contact support</a>
    </div>
</section>
@endsection

@push('scripts')
<script>
function trackDownload(os, version) {
    if (typeof gtag !== 'undefined') {
        gtag('event', 'download', { event_category: 'client', event_label: os + '_' + version, value: 1 });
    }
}
</script>
@endpush
