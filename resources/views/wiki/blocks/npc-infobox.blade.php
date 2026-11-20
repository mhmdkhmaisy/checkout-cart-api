{{-- NPC infobox. $npc (WikiNpc), $categoryLabel --}}
@php $F = \App\Services\Wiki\WikiFormat::class; @endphp
<aside class="wk-infobox" aria-label="{{ $npc->name }} details">
    <div class="wk-infobox-title">{{ $npc->name }}</div>
    @if ($render = $F::render('npc', $npc->npc_id))
        <div class="wk-infobox-icon wk-infobox-render"><img src="{{ $render }}" alt="{{ $npc->name }}" loading="lazy" decoding="async"></div>
    @endif
    @if ($npc->examine)
        <div class="wk-infobox-examine">&ldquo;{{ $npc->examine }}&rdquo;</div>
    @endif
    <dl>
        @if ($npc->category !== 'SHOPKEEPERS' || $npc->attackable)
        <dt>Combat level</dt><dd>{{ number_format($npc->combat) }}</dd>
        <dt>Hitpoints</dt><dd>{{ number_format($npc->hitpoints) }}</dd>
        @if ($npc->armor > 0)
            <dt>Armour</dt><dd title="A second health bar that is taken first">{{ number_format($npc->armor) }}</dd>
        @endif
        <dt>Max hit</dt><dd>{{ number_format($npc->max_hit) }}</dd>
        <dt>Attack speed</dt><dd>{{ $F::ticks($npc->attack_speed) }}</dd>
        <dt>Size</dt><dd>{{ $npc->size }}x{{ $npc->size }}</dd>
        <dt>Aggressive</dt><dd>{{ $npc->aggressive ? 'Yes' : 'No' }}</dd>
        @unless ($npc->attackable)
            <dt>Attackable</dt><dd>No</dd>
        @endunless
        <dt>Respawn</dt><dd>{{ $F::ticks($npc->respawn_ticks) }}</dd>
        @endif
        @if ($npc->slayer_task)
            @php $slayerPage = ['Blood' => 'blood-slayer', 'Galactic' => 'galactic-slayer'][$npc->slayer_task] ?? 'slayer'; @endphp
            <dt>Slayer task</dt><dd><a href="{{ route('wiki.page', $slayerPage) }}">{{ $npc->slayer_task }}</a></dd>
        @endif
        @if ($npc->slayer_level > 0)
            <dt>Slayer level</dt><dd>{{ $npc->slayer_level }}</dd>
        @endif
        @if ($categoryLabel)
            <dt>Group</dt><dd>{{ $categoryLabel }}</dd>
        @endif
        <dt>NPC id</dt><dd>{{ $npc->npc_id }}</dd>
        @php
            // Where it is and what it takes (optional bundle fields npcs[].teleports / killRequirements)
            $wiki = app(\App\Services\Wiki\WikiData::class);
            $npcLink = function (?int $id, string $fallback) use ($wiki) {
                $other = $id ? $wiki->npc($id) : null;
                return $other && !$wiki->isHidden('npc', $id)
                    ? '<a href="' . e(route('wiki.npc', $id)) . '">' . e($other->name) . '</a>'
                    : e($fallback);
            };
            $teleports = $npc->teleports ?? [];
            $kills = $npc->kill_requirements ?? [];
        @endphp
        @if ($teleports || $kills)
            <dt class="wk-infobox-group">How to get there</dt>
            @foreach ($teleports as $t)
                <dt>Teleport</dt>
                <dd>{{ $t['tab'] }} &rsaquo; {{ $t['name'] }}</dd>
            @endforeach
            @foreach ($kills as $k)
                <dt>Requires</dt>
                <dd>{{ number_format($k['amount']) }} {!! $npcLink($k['npc'] ?? null, 'NPC ' . ($k['npc'] ?? '?')) !!} kills</dd>
            @endforeach
            @foreach ($teleports as $t)
                @foreach ($t['requirements'] ?? [] as $r)
                    @continue(($r['type'] ?? '') === 'kills' && in_array($r['npc'] ?? null, array_column($kills, 'npc'), true))
                    <dt>Requires</dt>
                    <dd>
                        @if (($r['type'] ?? '') === 'kills' && !empty($r['npc']))
                            {{ number_format($r['amount'] ?? 0) }} {!! $npcLink($r['npc'], $r['text']) !!} kills
                        @else
                            {{ $r['text'] }}
                        @endif
                    </dd>
                @endforeach
            @endforeach
        @endif
    </dl>
</aside>
