{{-- Drop table of an NPC. $npc, $table (WikiDropTable|null), $drops (WikiDrop, server order), $items (WikiItem by item_id) --}}
@php
    $F = \App\Services\Wiki\WikiFormat::class;
    $rule = $table?->drop_rate_rule ?? 'normal';
    $groups = [
        'always' => ['Always', 'Given on every kill.'],
        'main' => ['Main table', 'Tried rarest first; at most one main-table item per kill.'],
        'extra' => ['Extra rolls', 'Rolled separately on every kill; drop rate never helps these.'],
    ];
    $byKind = $drops->groupBy('kind');
@endphp
<section class="wk-block wk-drops" id="drops" aria-label="Drops">
    <div class="wk-block-head">
        <h2>Drops</h2>
        @if ($drops->isNotEmpty())
            @include('wiki.partials.droprate-input')
        @endif
    </div>
    @if ($drops->isEmpty())
        <p class="wk-empty">{{ $npc->name }} has no drop table.</p>
    @else
        <p class="wk-rule"><i class="fas fa-circle-info" aria-hidden="true"></i> {{ $F::RULES[$rule] ?? '' }}
            Odds are the table's own; pets, perks and double drops aren't included.</p>
        @foreach ($groups as $kind => [$title, $hint])
            @continue(!$byKind->has($kind))
            <h3 class="wk-subhead">{{ $title }} <small>{{ $hint }}</small></h3>
            <table class="wk-table">
                <thead><tr><th class="wk-col-item">Item</th><th>Quantity</th><th>Rarity</th></tr></thead>
                <tbody>
                    @foreach ($byKind[$kind] as $drop)
                        @php $item = $items[$drop->item_id] ?? null; @endphp
                        <tr>
                            <td class="wk-col-item">
                                <a href="{{ route('wiki.item', $drop->item_id) }}" class="wk-itemlink">
                                    @include('wiki.partials.icon', ['itemId' => $drop->item_id, 'name' => $item?->name])
                                    <span>{{ $item?->name ?? 'Item ' . $drop->item_id }}</span>
                                </a>
                                @if ($drop->rare) <span class="wk-tag wk-tag-rare">Rare</span> @endif
                                @if ($item?->is_bond) <span class="wk-tag">Bond</span> @endif
                            </td>
                            <td>{{ $F::quantity((int) $drop->min, (int) $drop->max) }}</td>
                            <td>@include('wiki.partials.odds', ['drop' => $drop, 'rule' => $rule, 'bond' => (bool) $item?->is_bond])</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        @endforeach
    @endif
</section>
