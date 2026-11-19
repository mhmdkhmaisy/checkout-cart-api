{{-- Equipment bonuses and special stats. $item (WikiItem). Renders nothing for items with no stats at all. --}}
@php
    $F = \App\Services\Wiki\WikiFormat::class;
    $special = array_filter([
        'Critical chance' => $item->crit_chance ? $F::signed($item->crit_chance) . '%' : null,
        'Critical damage' => $item->crit_damage ? $F::signed($item->crit_damage) . '%' : null,
        'Drop rate' => $item->drop_rate ? $F::signed($item->drop_rate) . '%' : null,
        'Double drop chance' => $item->double_drop ? $item->double_drop . '%' : null,
        'Area of effect' => $item->aoe ? $item->aoe . ' ' . ($item->aoe === 1 ? 'tile' : 'tiles') : null,
        'Hits per attack' => $item->hit_count > 1 ? $item->hit_count : null,
    ]);
    $hasBonuses = collect($F::BONUS_GROUPS)->flatMap(fn ($g) => array_keys($g))->contains(fn ($k) => (int) $item->$k !== 0);
@endphp
@if ($item->slot || $hasBonuses || $special)
    <section class="wk-block wk-stats" id="stats" aria-label="Stats">
        <div class="wk-block-head"><h2>Stats</h2></div>
        <div class="wk-bonus-grid">
            @foreach ($F::BONUS_GROUPS as $group => $keys)
                <div class="wk-bonus-group">
                    <h3>{{ $group }}</h3>
                    <dl>
                        @foreach ($keys as $key => $label)
                            @php $v = (int) $item->$key; @endphp
                            <dt>{{ $label }}</dt><dd class="{{ $v > 0 ? 'is-pos' : ($v < 0 ? 'is-neg' : 'is-zero') }}">{{ $F::signed($v) }}</dd>
                        @endforeach
                    </dl>
                </div>
            @endforeach
        </div>
        @if ($special)
            <dl class="wk-special">
                @foreach ($special as $label => $value)
                    <div><dt>{{ $label }}</dt><dd>{{ $value }}</dd></div>
                @endforeach
            </dl>
        @endif
    </section>
@endif
