{{-- An item upgrade recipe (the {{recipe}} block). $make, $needs [[id, amount]], $lost int[], $rate, $mark ?int,
     $items (WikiItem by item_id; a missing id is not on the wiki and is shown unlinked). --}}
@php
    $F = \App\Services\Wiki\WikiFormat::class;
    $name = fn ($id) => $items[$id]->name ?? ('Item ' . $id);
    $link = fn ($id) => isset($items[$id]) ? route('wiki.item', $id) : null;
    $short = function (int $n): string {
        foreach ([1_000_000_000 => 'B', 1_000_000 => 'M', 1_000 => 'K'] as $size => $unit) {
            if ($n >= $size * 10 || ($n >= $size && $n % $size === 0)) {
                return rtrim(rtrim(number_format($n / $size, 1, '.', ''), '0'), '.') . $unit;
            }
        }
        return number_format($n);
    };
    $lostNames = array_map($name, $lost);
@endphp
<div class="wk-recipe{{ $mark !== null ? ' is-usedin' : '' }}">
    <div class="wk-recipe-row">
        <ul class="wk-recipe-needs" aria-label="Ingredients">
            @foreach ($needs as $need)
                @php $isLost = in_array($need['id'], $lost, true); @endphp
                <li class="wk-recipe-item{{ $mark === $need['id'] ? ' is-marked' : '' }}{{ $isLost ? ' is-lost' : '' }}"
                    title="{{ number_format($need['amount']) }} × {{ $name($need['id']) }}{{ $isLost ? ' (lost if the upgrade fails)' : '' }}">
                    <span class="wk-recipe-slot">
                        @include('wiki.partials.icon', ['itemId' => $need['id'], 'name' => $name($need['id'])])
                        @if ($need['amount'] > 1)<span class="wk-recipe-qty">{{ $short($need['amount']) }}</span>@endif
                        @if ($isLost)<span class="wk-recipe-lost" aria-hidden="true"><i class="fas fa-fire"></i></span>@endif
                    </span>
                    @if ($link($need['id']))
                        <a href="{{ $link($need['id']) }}" class="wk-recipe-name">{{ $name($need['id']) }}</a>
                    @else
                        <span class="wk-recipe-name is-off">{{ $name($need['id']) }}</span>
                    @endif
                </li>
            @endforeach
        </ul>
        <span class="wk-recipe-arrow" aria-hidden="true"><i class="fas fa-arrow-right-long"></i></span>
        <div class="wk-recipe-item wk-recipe-result{{ $mark === $make ? ' is-marked' : '' }}">
            <span class="wk-recipe-slot">@include('wiki.partials.icon', ['itemId' => $make, 'name' => $name($make)])</span>
            @if ($link($make))
                <a href="{{ $link($make) }}" class="wk-recipe-name">{{ $name($make) }}</a>
            @else
                <span class="wk-recipe-name is-off">{{ $name($make) }}</span>
            @endif
        </div>
    </div>
    <div class="wk-recipe-meta">
        <span class="wk-recipe-tag"><i class="fas fa-hammer" aria-hidden="true"></i> Item upgrader</span>
        @if ($rate >= 100)
            <span class="wk-recipe-tag is-sure"><i class="fas fa-check" aria-hidden="true"></i> Always works</span>
        @else
            <span class="wk-recipe-tag is-rate"><i class="fas fa-dice" aria-hidden="true"></i> {{ $rate }}% success</span>
            @if ($lostNames)
                <span class="wk-recipe-note"><i class="fas fa-fire" aria-hidden="true"></i> On a failure you lose
                    {{ count($lostNames) === count($needs) ? 'everything' : implode(', ', array_slice($lostNames, 0, -1)) . (count($lostNames) > 1 ? ' and ' : '') . end($lostNames) }}.</span>
            @else
                <span class="wk-recipe-note">Nothing is lost on a failure.</span>
            @endif
        @endif
    </div>
</div>
