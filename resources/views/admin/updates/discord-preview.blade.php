@extends('admin.layout')

@section('title', 'Discord Preview - ' . $update->title)

@section('header', 'Discord Preview')

@section('content')
@php
    use App\Services\Updates\DiscordMarkdown;

    // Group each message's embeds the way Discord shows them: embeds sharing a url form one gallery.
    $group = function (array $embeds): array {
        $out = [];
        foreach ($embeds as $embed) {
            $last = array_key_last($out);
            if ($last !== null && isset($embed['url'], $out[$last]['url']) && $embed['url'] === $out[$last]['url']) {
                if (isset($embed['image']['url'])) {
                    $out[$last]['_images'][] = $embed['image']['url'];
                }
                continue;
            }
            $embed['_images'] = isset($embed['image']['url']) ? [$embed['image']['url']] : [];
            $out[] = $embed;
        }
        return $out;
    };
    $embedCount = array_sum(array_map(fn ($m) => count($m['embeds'] ?? []), $messages));
@endphp

<style>
    .dc-wrap { background: #313338; color: #dbdee1; border-radius: 8px; padding: 16px 20px; font-family: "gg sans", "Noto Sans", "Helvetica Neue", Helvetica, Arial, sans-serif; font-size: 15px; line-height: 1.375; }
    .dc-msg { display: flex; gap: 14px; padding: 6px 0; }
    .dc-msg + .dc-msg { border-top: 1px dashed #4e5058; margin-top: 10px; padding-top: 16px; }
    .dc-avatar { width: 40px; height: 40px; border-radius: 50%; background: #5865f2; flex-shrink: 0; display: flex; align-items: center; justify-content: center; color: #fff; font-size: 18px; }
    .dc-body { min-width: 0; flex: 1; }
    .dc-name { color: #f2f3f5; font-weight: 600; }
    .dc-badge { background: #5865f2; color: #fff; font-size: 10px; font-weight: 600; padding: 1px 4px; border-radius: 3px; margin-left: 4px; vertical-align: 1px; }
    .dc-meta { color: #949ba4; font-size: 12px; margin-left: 6px; }
    .dc-content { margin-top: 2px; word-wrap: break-word; }
    .dc-embed { display: grid; max-width: 516px; background: #2b2d31; border-left: 4px solid #1e1f22; border-radius: 4px; padding: 8px 16px 16px 12px; margin-top: 8px; box-sizing: border-box; }
    .dc-embed-title { color: #f2f3f5; font-weight: 600; font-size: 16px; margin-top: 8px; }
    .dc-embed-desc { font-size: 14px; margin-top: 8px; word-wrap: break-word; }
    .dc-embed-images { margin-top: 16px; display: grid; gap: 4px; }
    .dc-embed-images.n2, .dc-embed-images.n4 { grid-template-columns: 1fr 1fr; }
    .dc-embed-images.n3 { grid-template-columns: 2fr 1fr; grid-template-rows: 1fr 1fr; }
    .dc-embed-images.n3 img:first-child { grid-row: span 2; }
    .dc-embed-images img { width: 100%; height: 100%; max-height: 300px; object-fit: cover; border-radius: 4px; background: #1e1f22; }
    .dc-embed-images.n1 img { width: auto; max-width: 100%; object-fit: contain; }
    .dc-embed-footer { color: #b5bac1; font-size: 12px; margin-top: 8px; }
    .dc-h1 { font-size: 1.5em; font-weight: 700; color: #f2f3f5; margin: 8px 0 4px; line-height: 1.25; }
    .dc-h2 { font-size: 1.25em; font-weight: 700; color: #f2f3f5; margin: 8px 0 4px; line-height: 1.25; }
    .dc-h3 { font-size: 1em; font-weight: 700; color: #f2f3f5; margin: 8px 0 4px; line-height: 1.25; }
    .dc-subtext { color: #949ba4; font-size: 0.8em; }
    .dc-quote { border-left: 4px solid #4e5058; padding: 0 8px 0 12px; margin: 2px 0; }
    .dc-code { background: #1e1f22; border-radius: 3px; padding: 0 3px; font-family: Consolas, "Courier New", monospace; font-size: 0.875em; }
    .dc-codeblock { background: #1e1f22; border: 1px solid #1e1f22; border-radius: 4px; padding: 7px; margin: 6px 0; font-family: Consolas, "Courier New", monospace; font-size: 0.875em; white-space: pre-wrap; color: #dbdee1; }
    .dc-spoiler { background: #1e1f22; color: transparent; border-radius: 3px; }
    .dc-spoiler:hover { color: inherit; }
    .dc-wrap a { color: #00a8fc; }
    .dc-wrap a:hover { text-decoration: underline; }
    .dc-break { text-align: center; color: #949ba4; font-size: 12px; margin: 14px 0 4px; }
</style>

<div class="mb-6 flex flex-wrap justify-between items-center gap-3">
    <div>
        <h2 class="text-2xl font-bold text-dragon-silver">{{ $update->title }}</h2>
        <p class="text-dragon-silver-dark text-sm mt-1">
            {{ count($messages) }} message(s), {{ $embedCount }} embed(s). Nothing is sent from this page.
            This is the <strong>saved</strong> version; save the update first to preview changes.
        </p>
    </div>
    <div class="flex gap-3">
        <a href="{{ route('admin.updates.edit', $update) }}" class="px-4 py-2 bg-blue-600 hover:bg-blue-700 text-white rounded-lg transition-colors">
            <i class="fas fa-edit mr-2"></i> Edit update
        </a>
        <a href="{{ route('admin.updates.index') }}" class="px-4 py-2 bg-dragon-black border border-dragon-border text-dragon-silver hover:bg-dragon-border rounded-lg transition-colors">
            <i class="fas fa-arrow-left mr-2"></i> Back to updates
        </a>
    </div>
</div>

@if($posts->isNotEmpty())
    <div class="mb-6 p-4 bg-dragon-surface border border-dragon-border rounded-lg text-sm text-dragon-silver">
        <p class="font-semibold mb-2"><i class="fab fa-discord text-indigo-400 mr-1"></i> Already on Discord</p>
        <ul class="space-y-1 text-dragon-silver-dark">
            @foreach($posts as $post)
                <li>
                    <span class="text-dragon-silver">{{ $post->webhook->name ?? 'Deleted webhook' }}</span>:
                    {{ count($post->message_ids ?? []) }} message(s),
                    first sent {{ $post->first_sent_at->format('M d, Y H:i') }},
                    last {{ ['sent' => 'posted', 'edited' => 'edited', 'reposted' => 're-posted'][$post->last_action] ?? $post->last_action }}
                    {{ $post->last_sent_at->format('M d, Y H:i') }}
                </li>
            @endforeach
        </ul>
        @php $maxOld = $posts->map(fn ($p) => count($p->message_ids ?? []))->min(); @endphp
        @if(count($messages) > $maxOld)
            <p class="mt-2 text-yellow-400"><i class="fas fa-exclamation-triangle mr-1"></i>
                This version needs {{ count($messages) }} message(s) but a posted copy has {{ $maxOld }}, so "Update existing post" will delete and re-post it there.</p>
        @endif
    </div>
@endif

<div class="dc-wrap">
    @foreach($messages as $i => $message)
        @if($i > 0)
            <div class="dc-break">— message {{ $i + 1 }} of {{ count($messages) }} —</div>
        @endif
        <div class="dc-msg">
            <div class="dc-avatar"><i class="fab fa-discord"></i></div>
            <div class="dc-body">
                @if($i === 0)
                    <div><span class="dc-name">Aragon Updates</span><span class="dc-badge">APP</span><span class="dc-meta">Today</span></div>
                @endif
                @if(!empty($message['content']))
                    <div class="dc-content">{!! DiscordMarkdown::toHtml($message['content']) !!}</div>
                @endif
                @foreach($group($message['embeds'] ?? []) as $embed)
                    <div class="dc-embed" style="border-left-color: #{{ sprintf('%06X', $embed['color'] ?? 0x1E1F22) }}">
                        @if(!empty($embed['title']))
                            <div class="dc-embed-title">{!! DiscordMarkdown::toHtml($embed['title']) !!}</div>
                        @endif
                        @if(!empty($embed['description']))
                            <div class="dc-embed-desc">{!! DiscordMarkdown::toHtml($embed['description']) !!}</div>
                        @endif
                        @if($embed['_images'])
                            <div class="dc-embed-images n{{ min(count($embed['_images']), 4) }}">
                                @foreach($embed['_images'] as $src)
                                    <img src="{{ $src }}" alt="" loading="lazy">
                                @endforeach
                            </div>
                        @endif
                        @if(!empty($embed['footer']['text']))
                            <div class="dc-embed-footer">{{ $embed['footer']['text'] }}</div>
                        @endif
                    </div>
                @endforeach
            </div>
        </div>
    @endforeach
</div>

<details class="mt-6 bg-dragon-surface border border-dragon-border rounded-lg">
    <summary class="px-4 py-3 cursor-pointer text-dragon-silver font-semibold">Raw webhook payloads (JSON)</summary>
    <pre class="px-4 pb-4 text-xs text-dragon-silver-dark overflow-x-auto">{{ json_encode($messages, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) }}</pre>
</details>
@endsection
