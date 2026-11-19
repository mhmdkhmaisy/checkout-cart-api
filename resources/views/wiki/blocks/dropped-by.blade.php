{{-- Every NPC that drops the item. $item, $droppedBy ([npc, drop, rule], ...) --}}
@php $F = \App\Services\Wiki\WikiFormat::class; @endphp
<section class="wk-block wk-droppedby" id="dropped-by" aria-label="Dropped by">
    <div class="wk-block-head">
        <h2>Dropped by</h2>
        @if ($droppedBy->isNotEmpty())
            @include('wiki.partials.droprate-input')
        @endif
    </div>
    @if ($droppedBy->isEmpty())
        <p class="wk-empty">No monster drops this item.</p>
    @else
        <table class="wk-table">
            <thead><tr><th class="wk-col-item">Monster</th><th>Combat</th><th>Quantity</th><th>Rarity</th></tr></thead>
            <tbody>
                @foreach ($droppedBy as $row)
                    <tr>
                        <td class="wk-col-item">
                            <a href="{{ route('wiki.npc', $row['npc']->npc_id) }}">{{ $row['npc']->name }}</a>
                            @if ($row['drop']->kind === 'extra') <span class="wk-tag">Extra roll</span> @endif
                            @if ($row['drop']->rare) <span class="wk-tag wk-tag-rare">Rare</span> @endif
                        </td>
                        <td>{{ number_format($row['npc']->combat) }}</td>
                        <td>{{ $F::quantity((int) $row['drop']->min, (int) $row['drop']->max) }}</td>
                        <td>@include('wiki.partials.odds', ['drop' => $row['drop'], 'rule' => $row['rule'], 'bond' => (bool) $item->is_bond])</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    @endif
</section>
