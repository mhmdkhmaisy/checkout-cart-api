{{-- A derived list (both designs; also the {{list}} block). $list from WikiLists::get, $embedded (no sorting links,
     first rows only with an "All N" link) --}}
@php
    $F = \App\Services\Wiki\WikiFormat::class;
    $rows = $list['rows'];
    $sortUrl = function (string $col) use ($list) {
        $dir = $list['sort'] === $col && $list['dir'] === 'asc' ? 'desc' : 'asc';
        return $list['url'] . '?' . http_build_query(['sort' => $col, 'dir' => $dir]);
    };
@endphp
<section class="wk-block wk-list" aria-label="{{ $list['title'] }}">
    <div class="wk-block-head">
        <h2>@if ($embedded)<a href="{{ $list['url'] }}">{{ $list['title'] }}</a>@else{{ $list['title'] }}@endif</h2>
        <span class="wk-count">{{ number_format($rows->total()) }}</span>
        @if ($list['kind'] === 'drops' && $rows->total() > 0)
            @include('wiki.partials.droprate-input')
        @endif
    </div>
    @if ($rows->total() === 0)
        <p class="wk-empty">Nothing in the published game data for this list.</p>
    @else
        @if ($list['kind'] === 'drops')
            <p class="wk-rule"><i class="fas fa-circle-info" aria-hidden="true"></i> Odds are each table's own, with its drop-rate rule; pets, perks and double drops aren't included.</p>
        @endif
        <div class="wk-tablewrap">
            <table class="wk-table">
                <thead>
                    <tr>
                        @foreach ($list['columns'] as $col => $label)
                            @php $first = $loop->first || ($list['kind'] === 'drops' && $col === 'npc'); @endphp
                            <th class="{{ $first ? 'wk-col-item' : '' }}" @if (!$embedded && $list['sort'] === $col) aria-sort="{{ $list['dir'] === 'asc' ? 'ascending' : 'descending' }}" @endif>
                                @if (!$embedded && in_array($col, $list['sortable'], true))
                                    <a href="{{ $sortUrl($col) }}" class="wk-sort {{ $list['sort'] === $col ? 'is-' . $list['dir'] : '' }}">{{ $label }}</a>
                                @else
                                    {{ $label }}
                                @endif
                            </th>
                        @endforeach
                    </tr>
                </thead>
                <tbody>
                    @foreach ($rows as $row)
                        @if ($list['kind'] === 'npcs')
                            <tr>
                                <td class="wk-col-item"><a href="{{ route('wiki.npc', $row->npc_id) }}">{{ $row->name }}</a></td>
                                <td>{{ number_format($row->combat) }}</td>
                                <td>{{ number_format($row->hitpoints) }}</td>
                                <td>{{ number_format($row->max_hit) }}</td>
                                <td>{{ $row->slayer_task ?? '–' }}</td>
                            </tr>
                        @elseif ($list['kind'] === 'pets')
                            <tr>
                                <td class="wk-col-item">
                                    <a href="{{ route('wiki.item', $row->item_id) }}" class="wk-itemlink">
                                        @include('wiki.partials.icon', ['itemId' => $row->item_id, 'name' => $row->name])
                                        <span>{{ $row->name }}</span>
                                    </a>
                                </td>
                                <td class="wk-pet-effects">
                                    @if ($row->pet_effects)
                                        <ul>@foreach ($row->pet_effects as $effect)<li>{{ $effect }}</li>@endforeach</ul>
                                    @elseif ($row->pet_npc_id !== null)
                                        No effects (looks only)
                                    @else
                                        –
                                    @endif
                                </td>
                                <td>{{ ($n = $list['extra']['droppers'][$row->item_id] ?? 0) ? number_format($n) . ' ' . ($n === 1 ? 'monster' : 'monsters') : '–' }}</td>
                            </tr>
                        @elseif ($list['kind'] === 'items')
                            <tr>
                                <td class="wk-col-item">
                                    <a href="{{ route('wiki.item', $row->item_id) }}" class="wk-itemlink">
                                        @include('wiki.partials.icon', ['itemId' => $row->item_id, 'name' => $row->name])
                                        <span>{{ $row->name }}</span>
                                    </a>
                                    @if ($row->is_bond) <span class="wk-tag">Bond</span> @endif
                                </td>
                                <td>{{ $F::slot($row->slot) ?? '–' }}</td>
                                <td>{{ $F::signed((int) $row->strength) }}</td>
                                <td>{{ $F::signed((int) $row->ranged_strength) }}</td>
                                <td>{{ $F::signed((int) $row->magic_damage) }}</td>
                                <td>{{ $F::signed((int) $row->prayer) }}</td>
                                <td>{{ ($n = $list['extra']['droppers'][$row->item_id] ?? 0) ? number_format($n) . ' ' . ($n === 1 ? 'monster' : 'monsters') : '–' }}</td>
                            </tr>
                        @else
                            <tr>
                                <td class="wk-col-item">
                                    <a href="{{ route('wiki.item', $row['drop']->item_id) }}" class="wk-itemlink">
                                        @include('wiki.partials.icon', ['itemId' => $row['drop']->item_id, 'name' => $row['item']?->name])
                                        <span>{{ $row['item']?->name ?? 'Item ' . $row['drop']->item_id }}</span>
                                    </a>
                                    @if ($row['drop']->rare) <span class="wk-tag wk-tag-rare">Rare</span> @endif
                                </td>
                                <td class="wk-col-item"><a href="{{ route('wiki.npc', $row['npc']->npc_id) }}">{{ $row['npc']->name }}</a></td>
                                <td>{{ $F::quantity((int) $row['drop']->min, (int) $row['drop']->max) }}</td>
                                <td>@include('wiki.partials.odds', ['drop' => $row['drop'], 'rule' => $row['rule'], 'bond' => (bool) $row['item']?->is_bond])</td>
                            </tr>
                        @endif
                    @endforeach
                </tbody>
            </table>
        </div>
        @if ($embedded)
            @if ($rows->total() > $rows->count())
                <a href="{{ $list['url'] }}" class="wk-more">All {{ number_format($rows->total()) }} &rsaquo;</a>
            @endif
        @elseif ($rows->hasPages())
            <div class="wk-pager">{{ $rows->links() }}</div>
        @endif
    @endif
</section>
