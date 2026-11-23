{{-- One collection log (the {{log}} block): the game's collection log window as a page of item slots in the game's
     order, then what completing it pays. $log (WikiCollectionLog), $slots ([{item, name}] without hidden items),
     $items (WikiItem by item_id; a missing id is not on the wiki and is shown unlinked). --}}
@php
    $nameOf = fn ($r) => $items[$r['item']]->name ?? ($r['name'] !== '' ? $r['name'] : 'Item ' . $r['item']);
    $short = fn (int $n) => $n >= 1_000_000_000 ? rtrim(rtrim(number_format($n / 1e9, 1), '0'), '.') . 'B'
        : ($n >= 1_000_000 ? rtrim(rtrim(number_format($n / 1e6, 1), '0'), '.') . 'M'
        : ($n >= 100_000 ? intdiv($n, 1000) . 'K' : number_format($n)));
    $count = count($slots);
@endphp
<section class="wk-block wk-clog" aria-label="Collection log: {{ $log->name }}">
    <header class="wk-clog-head">
        <i class="fas fa-book-open wk-clog-mark" aria-hidden="true"></i>
        <span class="wk-clog-title">{{ $log->name }}</span>
        <span class="wk-clog-tab" title="The tab of the collection log window it is in">{{ $log->typeLabel() }}</span>
        <span class="wk-clog-count">{{ $count }} {{ $count === 1 ? 'item' : 'items' }}</span>
    </header>
    <ul class="wk-clog-grid">
        @foreach ($slots as $r)
            <li class="wk-clog-item">
                @if (isset($items[$r['item']]))
                    <a href="{{ route('wiki.item', $r['item']) }}" title="{{ $nameOf($r) }}">
                        @include('wiki.partials.icon', ['itemId' => $r['item'], 'name' => $nameOf($r)])
                        <span class="wk-clog-name">{{ $nameOf($r) }}</span>
                    </a>
                @else
                    <span title="{{ $nameOf($r) }}">
                        @include('wiki.partials.icon', ['itemId' => $r['item'], 'name' => $nameOf($r)])
                        <span class="wk-clog-name">{{ $nameOf($r) }}</span>
                    </span>
                @endif
            </li>
        @endforeach
    </ul>
    @if ($log->reward)
        @php $rewards = array_merge([$log->reward], $log->bonus ?? []); @endphp
        <footer class="wk-clog-reward">
            <span class="wk-clog-reward-label"><i class="fas fa-trophy" aria-hidden="true"></i> Completing it pays</span>
            <span class="wk-clog-reward-items">
                @foreach ($rewards as $i => $r)
                    @if ($i > 0)<span class="wk-clog-plus" aria-hidden="true">+</span>@endif
                    <span class="wk-clog-prize">
                        <span class="wk-clog-prize-slot">
                            @include('wiki.partials.icon', ['itemId' => $r['item'], 'name' => $nameOf($r)])
                            @if ((int) $r['amount'] > 1)
                                <span class="wk-clog-qty" title="{{ number_format((int) $r['amount']) }}">{{ $short((int) $r['amount']) }}</span>
                            @endif
                        </span>
                        @if (isset($items[$r['item']]))
                            <a href="{{ route('wiki.item', $r['item']) }}">{{ $nameOf($r) }}</a>
                        @else
                            <span>{{ $nameOf($r) }}</span>
                        @endif
                    </span>
                @endforeach
            </span>
            <span class="wk-clog-note">Paid as soon as the log is complete, into your inventory (or your bank if it is full).</span>
        </footer>
    @endif
</section>
