@extends('admin.layout')

@section('title', 'API Documentation - RSPS System Admin')

@php
    // Endpoint content lives in admin/partials/api-docs-data.php (checked against the controllers 2026-11-19).
    $docSections = require resource_path('views/admin/partials/api-docs-data.php');
    $methodClass = function ($method) {
        $m = strtolower(strtok($method, ' '));
        return in_array($m, ['get', 'post', 'patch', 'delete']) ? 'method-' . $m : 'method-any';
    };
@endphp

@section('content')
<style>
    .sidebar-nav { position: sticky; top: 90px; max-height: calc(100vh - 110px); overflow-y: auto; }
    .sidebar-nav a { transition: all 0.2s ease; border-left: 3px solid transparent; padding-left: 0.75rem; }
    .sidebar-nav a:hover { background: rgba(212, 0, 0, 0.1); border-left-color: #d40000; }
    .sidebar-nav a.active { background: rgba(212, 0, 0, 0.15); border-left-color: #d40000; color: #ff4d5e; }
    .method-badge { display: inline-block; padding: 0.25rem 0.75rem; border-radius: 0.375rem; font-weight: 600; font-size: 0.75rem; letter-spacing: 0.05em; text-transform: uppercase; flex-shrink: 0; }
    .method-get { background: #10b981; color: white; }
    .method-post { background: #3b82f6; color: white; }
    .method-patch { background: #f59e0b; color: white; }
    .method-delete { background: #ef4444; color: white; }
    .method-any { background: #6366f1; color: white; }
    .endpoint-card { border-left: 3px solid #333333; transition: border-color 0.3s ease, background 0.3s ease; }
    .endpoint-card:hover { border-left-color: #d40000; background: rgba(212, 0, 0, 0.04); }
    .api-docs code { background: #0a0a0a; padding: 0.125rem 0.375rem; border-radius: 0.25rem; border: 1px solid #333333; font-family: 'Courier New', monospace; font-size: 0.85rem; word-break: break-word; }
    .api-docs pre { position: relative; }
    .api-docs pre code { display: block; padding: 1rem; overflow-x: auto; line-height: 1.5; border: 0; white-space: pre; word-break: normal; }
    .param-required { color: #ef4444; font-weight: 600; font-size: 0.7rem; }
    .param-optional { color: #6b7280; font-weight: 600; font-size: 0.7rem; }
    .auth-chip { font-size: 0.72rem; padding: 0.15rem 0.55rem; border-radius: 999px; border: 1px solid #333; color: #a3a7b3; white-space: nowrap; }
    .auth-chip.none { border-color: #7f1d1d; color: #fca5a5; }
    .api-table { width: 100%; font-size: 0.875rem; }
    .api-table th { text-align: left; padding: 0.5rem 0.75rem; color: #a3a7b3; font-weight: 600; border-bottom: 1px solid #333; }
    .api-table td { padding: 0.5rem 0.75rem; border-bottom: 1px solid rgba(255, 255, 255, 0.05); vertical-align: top; }
    @media (max-width: 1024px) { .api-docs-side { display: none; } }
</style>

<div class="api-docs container mx-auto px-2 md:px-6 py-6">
    <div class="flex gap-8">
        <!-- Sidebar Navigation -->
        <div class="api-docs-side w-60 flex-shrink-0">
            <div class="sidebar-nav glass-effect rounded-lg p-4 border border-dragon-border">
                <h3 class="text-lg font-bold text-dragon-red mb-4 flex items-center">
                    <i class="fas fa-book mr-2"></i>API Reference
                </h3>
                <nav class="space-y-1">
                    <a href="#overview" class="block py-2 text-sm text-dragon-silver-dark hover:text-dragon-red"><i class="fas fa-info-circle mr-2 w-4"></i>Overview</a>
                    @foreach ($docSections as $section)
                        <a href="#{{ $section['id'] }}" class="block py-2 text-sm text-dragon-silver-dark hover:text-dragon-red"><i class="fas {{ $section['icon'] }} mr-2 w-4"></i>{{ $section['title'] }}</a>
                    @endforeach
                    <a href="#errors" class="block py-2 text-sm text-dragon-silver-dark hover:text-dragon-red"><i class="fas fa-exclamation-triangle mr-2 w-4"></i>Errors</a>
                    <a href="#known-issues" class="block py-2 text-sm text-dragon-silver-dark hover:text-dragon-red"><i class="fas fa-shield-halved mr-2 w-4"></i>Known issues</a>
                </nav>
            </div>
        </div>

        <!-- Main Content -->
        <div class="flex-1 min-w-0">
            <div class="glass-effect rounded-lg shadow-lg p-5 md:p-8 border border-dragon-border">

                <!-- Overview -->
                <section id="overview" class="mb-12">
                    <h1 class="text-3xl md:text-4xl font-bold text-dragon-red dragon-text-glow mb-4 flex items-center">
                        <i class="fas fa-code mr-3"></i>API Documentation
                    </h1>
                    <p class="text-dragon-silver-dark mb-4">
                        Every endpoint the store, game server, launcher and toplists call, as the code handles it today. JSON endpoints live under <code>/api</code>; voting and client downloads are web routes on the site root.
                    </p>
                    <div class="bg-blue-500/10 border-l-4 border-blue-500 p-4 rounded mb-6">
                        <p class="text-dragon-silver"><strong>Base URL:</strong> <code class="text-blue-400">{{ url('/') }}</code></p>
                        <p class="text-dragon-silver-dark text-sm mt-2">Send <code>Accept: application/json</code> so validation and 404 errors come back as JSON instead of a redirect or HTML page.</p>
                    </div>

                    <h2 class="text-2xl font-bold text-dragon-red mb-4 flex items-center"><i class="fas fa-key mr-3"></i>Authentication</h2>
                    <div class="overflow-x-auto mb-4">
                        <table class="api-table">
                            <thead><tr><th>Who</th><th>Endpoints</th><th>How</th></tr></thead>
                            <tbody>
                                <tr><td class="text-dragon-silver">Game server</td><td><code>/api/claim/*</code>, <code>/api/claimVote/*</code></td><td class="text-dragon-silver-dark">Header <code>ARAGON-AUTH: &lt;RSPS_SERVER_KEY&gt;</code>. Missing or wrong: 401 <code>{"success":false,"error":"Unauthorized"}</code>; key not set on the site: 500 <code>"Server key not configured"</code>.</td></tr>
                                <tr><td class="text-dragon-silver">Coinbase</td><td><code>/api/webhooks/coinbase</code></td><td class="text-dragon-silver-dark"><code>X-CC-Webhook-Signature</code>, HMAC-SHA256 of the body with <code>COINBASE_WEBHOOK_SECRET</code>.</td></tr>
                                <tr><td class="text-dragon-silver">Browser</td><td>Vote <code>POST</code> routes</td><td class="text-dragon-silver-dark">Session cookie and CSRF token (<code>_token</code> or <code>X-CSRF-TOKEN</code>).</td></tr>
                                <tr><td class="text-dragon-silver">Everyone</td><td>Everything else</td><td class="text-dragon-silver-dark">Public: products, checkout, patches, cache files, news, client downloads, the PayPal webhook and the <code>/api/admin</code> order routes.</td></tr>
                            </tbody>
                        </table>
                    </div>

                    <h2 class="text-2xl font-bold text-dragon-red mb-4 mt-8 flex items-center"><i class="fas fa-gauge mr-3"></i>Rate limits</h2>
                    <p class="text-dragon-silver-dark mb-2">
                        All <code>/api</code> routes share a limit of 60 requests per minute per IP (<code>X-RateLimit-*</code> headers, 429 <code>{"message":"Too Many Attempts."}</code> with <code>Retry-After</code> when exceeded). <code>/api/updates</code> adds 60/min and 30/min on a single post. Checkout has no limit of its own.
                    </p>
                    <div class="bg-yellow-500/10 border-l-4 border-yellow-500 p-4 rounded">
                        <p class="text-dragon-silver text-sm"><i class="fas fa-exclamation-triangle mr-2"></i>These limits are not enforced right now: the app has no <code>config/cache.php</code>, so the cache and rate limiter fall back to a store that keeps nothing. Every response shows <code>X-RateLimit-Remaining: 60</code> and no request gets a 429. The server-side caches listed below (patches, news) are skipped for the same reason.</p>
                    </div>
                </section>

                @foreach ($docSections as $section)
                    <section id="{{ $section['id'] }}" class="mb-12">
                        <h2 class="text-3xl font-bold text-dragon-red mb-3 flex items-center">
                            <i class="fas {{ $section['icon'] }} mr-3"></i>{{ $section['title'] }}
                        </h2>
                        <p class="text-dragon-silver-dark mb-6">{{ $section['intro'] }}</p>
                        @if (!empty($section['warning']))
                            <div class="bg-red-500/10 border-l-4 border-red-500 p-4 rounded mb-6">
                                <p class="text-dragon-silver text-sm"><i class="fas fa-triangle-exclamation mr-2 text-red-400"></i><strong>No authentication.</strong> Anyone who knows these URLs can read every order and change any order's status, including to <code>paid</code>, which makes it claimable in game.</p>
                            </div>
                        @endif

                        @foreach ($section['endpoints'] as $ep)
                            <div class="endpoint-card bg-dragon-surface rounded-lg p-5 md:p-6 mb-6 border border-dragon-border">
                                <div class="flex flex-wrap items-center gap-3 mb-3">
                                    <span class="method-badge {{ $methodClass($ep['method']) }}">{{ $ep['method'] }}</span>
                                    <code class="text-dragon-silver text-base md:text-lg">{{ $ep['path'] }}</code>
                                    <span class="auth-chip {{ str_starts_with($ep['auth'], 'None') ? 'none' : '' }}"><i class="fas {{ $ep['auth'] === 'Public' || str_starts_with($ep['auth'], 'Public') ? 'fa-globe' : (str_starts_with($ep['auth'], 'None') ? 'fa-lock-open' : 'fa-lock') }} mr-1"></i>{{ $ep['auth'] }}</span>
                                </div>
                                <p class="text-dragon-silver-dark mb-4">{{ $ep['summary'] }}</p>

                                @if (!empty($ep['params']))
                                    <div class="mb-4">
                                        <h4 class="text-sm font-semibold text-dragon-red mb-2 uppercase tracking-wide">Parameters</h4>
                                        <div class="bg-dragon-black/50 rounded border border-dragon-border p-4 space-y-2">
                                            @foreach ($ep['params'] as [$name, $required, $rule, $desc])
                                                <div class="flex flex-wrap items-start gap-x-3 gap-y-1">
                                                    <code class="text-blue-400">{{ $name }}</code>
                                                    <span class="{{ $required ? 'param-required' : 'param-optional' }}">{{ $required ? 'REQUIRED' : 'OPTIONAL' }}</span>
                                                    <span class="text-dragon-silver text-sm">{{ $rule }}</span>
                                                    @if ($desc)<span class="text-dragon-silver-dark text-sm">{{ $desc }}</span>@endif
                                                </div>
                                            @endforeach
                                        </div>
                                    </div>
                                @endif

                                @if (!empty($ep['request']))
                                    <div class="mb-4">
                                        <h4 class="text-sm font-semibold text-dragon-red mb-2 uppercase tracking-wide">Request example</h4>
                                        <pre class="bg-dragon-black rounded border border-dragon-border"><code class="text-dragon-silver">{{ $ep['request'] }}</code></pre>
                                    </div>
                                @endif

                                @if (!empty($ep['events']))
                                    <div class="mb-4">
                                        <h4 class="text-sm font-semibold text-dragon-red mb-2 uppercase tracking-wide">Events</h4>
                                        <div class="overflow-x-auto">
                                            <table class="api-table">
                                                <tbody>
                                                    @foreach ($ep['events'] as [$event, $effect])
                                                        <tr><td class="whitespace-nowrap"><code class="text-blue-400">{{ $event }}</code></td><td class="text-dragon-silver-dark">{{ $effect }}</td></tr>
                                                    @endforeach
                                                </tbody>
                                            </table>
                                        </div>
                                    </div>
                                @endif

                                @if (!empty($ep['responses']))
                                    <div class="mb-4">
                                        <h4 class="text-sm font-semibold text-dragon-red mb-2 uppercase tracking-wide">Responses</h4>
                                        @foreach ($ep['responses'] as [$label, $body])
                                            <div class="mb-3">
                                                <div class="text-xs font-semibold mb-1 {{ str_starts_with($label, '2') || str_starts_with($label, '3') || !preg_match('/^\d/', $label) ? 'text-green-400' : 'text-red-400' }}">{{ $label }}</div>
                                                <pre class="bg-dragon-black rounded border border-dragon-border"><code class="{{ str_starts_with($label, '4') || str_starts_with($label, '5') ? 'text-red-300' : 'text-green-400' }}">{{ $body }}</code></pre>
                                            </div>
                                        @endforeach
                                    </div>
                                @endif

                                @if (!empty($ep['notes']))
                                    <div class="bg-dragon-black/50 rounded p-3 border border-dragon-border">
                                        <h4 class="text-sm font-semibold text-dragon-silver-dark mb-2"><i class="fas fa-info-circle mr-2"></i>Notes</h4>
                                        <ul class="text-sm text-dragon-silver-dark space-y-1 list-disc list-inside">
                                            @foreach ($ep['notes'] as $note)
                                                <li>{{ $note }}</li>
                                            @endforeach
                                        </ul>
                                    </div>
                                @endif
                            </div>
                        @endforeach
                    </section>
                @endforeach

                <!-- Errors -->
                <section id="errors" class="mb-12">
                    <h2 class="text-3xl font-bold text-dragon-red mb-3 flex items-center"><i class="fas fa-exclamation-triangle mr-3"></i>Errors</h2>
                    <p class="text-dragon-silver-dark mb-4">Endpoints that build their own errors are listed above. Everything else uses Laravel's default format, as JSON only when the request sends <code>Accept: application/json</code>:</p>
                    <div class="overflow-x-auto mb-4">
                        <table class="api-table">
                            <thead><tr><th>Case</th><th>JSON request</th><th>Other requests</th></tr></thead>
                            <tbody>
                                <tr><td class="text-dragon-silver">Validation</td><td><code>422 {"message":"The current version field is required.","errors":{"current_version":["The current version field is required."]}}</code></td><td class="text-dragon-silver-dark">302 back to the previous page</td></tr>
                                <tr><td class="text-dragon-silver">Not found</td><td><code>404 {"message":"No query results for model [App\\Models\\CachePatch] 999"}</code></td><td class="text-dragon-silver-dark">HTML 404 page</td></tr>
                                <tr><td class="text-dragon-silver">Server error</td><td><code>500 {"message":"Server Error"}</code></td><td class="text-dragon-silver-dark">HTML error page</td></tr>
                                <tr><td class="text-dragon-silver">Rate limit</td><td><code>429 {"message":"Too Many Attempts."}</code></td><td class="text-dragon-silver-dark">Not enforced at the moment (see Rate limits)</td></tr>
                            </tbody>
                        </table>
                    </div>
                    <p class="text-dragon-silver-dark text-sm">Checkout returns its own 422 shape (<code>success</code>, <code>error</code>, <code>details</code>). With <code>APP_DEBUG=true</code>, 404 and 500 JSON also include the exception and stack trace, so production must run with debug off.</p>
                </section>

                <!-- Known issues -->
                <section id="known-issues" class="mb-4">
                    <h2 class="text-3xl font-bold text-dragon-red mb-3 flex items-center"><i class="fas fa-shield-halved mr-3"></i>Known issues</h2>
                    <p class="text-dragon-silver-dark mb-4">Found while checking this page against the code (2026-11-19). Not fixed yet. (Checkout trusting the browser's prices was fixed the same day.)</p>
                    <ul class="space-y-3 text-sm">
                        <li class="bg-red-500/10 border-l-4 border-red-500 p-3 rounded text-dragon-silver"><strong><code>/api/admin/orders/*</code> has no authentication.</strong> Anyone can read all orders and set any order to paid. The admin panel does not use these routes.</li>
                        <li class="bg-red-500/10 border-l-4 border-red-500 p-3 rounded text-dragon-silver"><strong>Votes can be completed without voting.</strong> The vote uid is in the URL given to the player, and <code>/vote/callback?uid=…</code> accepts it without a secret (the secret is checked only when sent, and <code>TEST</code> always passes) and without any IP check.</li>
                        <li class="bg-yellow-500/10 border-l-4 border-yellow-500 p-3 rounded text-dragon-silver"><strong>PayPal webhook signatures are not verified.</strong> A forged refund or denial event can mark an order refunded or failed. Paid status is safe because captures are re-checked with PayPal.</li>
                        <li class="bg-yellow-500/10 border-l-4 border-yellow-500 p-3 rounded text-dragon-silver"><strong>No rate limiting or server caching</strong>, because <code>config/cache.php</code> is missing.</li>
                        <li class="bg-yellow-500/10 border-l-4 border-yellow-500 p-3 rounded text-dragon-silver"><strong>Anyone can fail a pending order</strong> by opening <code>/payment/cancel?order_id=N</code>, and <code>/payment/success?order_id=N</code> shows any order.</li>
                        <li class="bg-dragon-black/50 border-l-4 border-dragon-border p-3 rounded text-dragon-silver-dark">POST vote callbacks return 404 (only GET reaches the callback). <code>GET /api/user</code> always returns 500 (Sanctum is not installed). <code>/download/{os}/{version}</code> streams launchers through PHP instead of the CDN. The static <code>public/manifest.json</code> can hold old http URLs until a launcher is saved again.</li>
                    </ul>
                </section>
            </div>
        </div>
    </div>
</div>

<script>
// Smooth scrolling for navigation links
document.querySelectorAll('.sidebar-nav a').forEach(link => {
    link.addEventListener('click', function (e) {
        const target = document.querySelector(this.getAttribute('href'));
        if (!target) return;
        e.preventDefault();
        target.scrollIntoView({ behavior: 'smooth', block: 'start' });
        history.replaceState(null, '', this.getAttribute('href'));
    });
});

// Highlight the section in view
const docSections = document.querySelectorAll('.api-docs section[id]');
const docLinks = document.querySelectorAll('.sidebar-nav a');
function markActiveSection() {
    let current = '';
    docSections.forEach(section => {
        if (window.scrollY >= section.offsetTop - 200) current = section.id;
    });
    docLinks.forEach(link => link.classList.toggle('active', link.getAttribute('href') === '#' + current));
}
window.addEventListener('scroll', markActiveSection, { passive: true });
markActiveSection();

// Copy buttons on code blocks
document.querySelectorAll('.api-docs pre code').forEach(block => {
    const button = document.createElement('button');
    button.type = 'button';
    button.innerHTML = '<i class="fas fa-copy"></i>';
    button.className = 'absolute top-2 right-2 px-3 py-1 bg-dragon-red hover:bg-dragon-red-bright text-white rounded text-xs transition-colors';
    button.addEventListener('click', () => {
        navigator.clipboard.writeText(block.textContent);
        button.innerHTML = '<i class="fas fa-check"></i> Copied!';
        setTimeout(() => { button.innerHTML = '<i class="fas fa-copy"></i>'; }, 2000);
    });
    block.parentElement.appendChild(button);
});
</script>
@endsection
