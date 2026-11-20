{{-- Equipment bonuses. $item (WikiItem). Renders nothing for items with no combat bonus; the special stats (drop rate,
     double drops, crits, area of effect, hits) are in the infobox (WikiFormat::specialStats). --}}
@php
    $F = \App\Services\Wiki\WikiFormat::class;
    $hasBonuses = collect($F::BONUS_GROUPS)->flatMap(fn ($g) => array_keys($g))->contains(fn ($k) => (int) $item->$k !== 0);
@endphp
@if ($hasBonuses)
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
    </section>
@endif
