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
        @if ($npc->slayer_level > 0)
            <dt>Slayer level</dt><dd>{{ $npc->slayer_level }}</dd>
        @endif
        @if ($categoryLabel)
            <dt>Group</dt><dd>{{ $categoryLabel }}</dd>
        @endif
        <dt>NPC id</dt><dd>{{ $npc->npc_id }}</dd>
    </dl>
</aside>
