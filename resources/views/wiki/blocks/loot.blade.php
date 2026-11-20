{{-- Rewards of a loot box or key chest (the {{loot}} block). $table (WikiLootTable), $items (WikiItem by item_id;
     a missing id is not on the wiki and is shown unlinked). Never shows a reward's chance (owner's rule): boxes show the
     rarity in the colours of the game's box window, chests their two lists (Common and Rare rewards). --}}
@php
    $LT = \App\Models\WikiLootTable::class;
    $rewards = collect($table->rewards);
    $isChest = $table->kind === 'chest';
    $rarities = $rewards->pluck('rarity')->unique()->sortBy(fn ($r) => [$LT::rank($r), $r])->values();
    $sorted = fn ($rows) => $rows->sortBy(fn ($r) => $LT::rank($r['rarity']), SORT_REGULAR)->values();
    $groups = $isChest
        ? array_filter(['Common rewards' => $sorted($rewards->where('group', 'common')), 'Rare rewards' => $sorted($rewards->where('group', 'rare'))], fn ($g) => $g->isNotEmpty())
        : ['' => $sorted($rewards)];
    $nameOf = fn ($r) => $items[$r['item']]->name ?? ($r['name'] !== '' ? $r['name'] : 'Item ' . $r['item']);
@endphp
<section class="wk-block wk-loot" aria-label="{{ $isChest ? 'Chest rewards' : 'Contents' }} of {{ $table->name }}">
    <div class="wk-loot-key" aria-label="Rarity key">
        <span class="wk-loot-keylabel">{{ $isChest ? $table->name : 'Rarity' }}</span>
        @foreach ($rarities as $rarity)
            <span class="wk-rarity" style="--rarity: {{ $LT::colour($rarity) }}">{{ $rarity }}</span>
        @endforeach
        <span class="wk-loot-count">{{ $rewards->count() }} {{ $rewards->count() === 1 ? 'reward' : 'rewards' }}</span>
    </div>
    @foreach ($groups as $heading => $rows)
        @if ($heading !== '')
            <h3 class="wk-loot-group{{ $heading === 'Rare rewards' ? ' is-rare' : '' }}">{{ $heading }} <small>({{ $rows->count() }})</small></h3>
        @endif
        <table class="wk-table wk-loot-table">
            <thead><tr><th class="wk-col-item">Reward</th><th>Amount</th><th>Rarity</th></tr></thead>
            <tbody>
                @foreach ($rows as $r)
                    <tr style="--rarity: {{ $LT::colour($r['rarity']) }}">
                        <td class="wk-col-item">
                            <span class="wk-loot-item">
                                @include('wiki.partials.icon', ['itemId' => $r['item'], 'name' => $nameOf($r)])
                                @if (isset($items[$r['item']]))
                                    <a href="{{ route('wiki.item', $r['item']) }}">{{ $nameOf($r) }}</a>
                                @else
                                    <span>{{ $nameOf($r) }}</span>
                                @endif
                            </span>
                        </td>
                        <td>{{ number_format(max(1, (int) $r['amount'])) }}</td>
                        <td><span class="wk-rarity">{{ $r['rarity'] }}</span></td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    @endforeach
</section>
