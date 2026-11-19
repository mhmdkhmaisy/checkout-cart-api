{{-- Index of derived lists (both designs). $import, $lists (WikiLists::LISTS), $slots (slot => count) --}}
@if (!$import)
    <div class="wk-block wk-empty-state">
        <i class="fas fa-book-open" aria-hidden="true"></i>
        <p>No game data is published yet.</p>
    </div>
@else
    @php
        $groups = ['Monsters' => 'npcs', 'Items' => 'items', 'Drops' => 'drops'];
    @endphp
    <div class="wk-home-pages">
        @foreach ($groups as $heading => $kind)
            <section class="wk-block" aria-label="{{ $heading }}">
                <div class="wk-block-head"><h2>{{ $heading }}</h2></div>
                <ul class="wk-pagelist">
                    @foreach ($lists as $key => [$title, $listKind, $filter, $description])
                        @continue($listKind !== $kind)
                        <li><a href="{{ route('wiki.list', $key) }}">{{ $title }}</a> <small>{{ $description }}</small></li>
                    @endforeach
                </ul>
            </section>
        @endforeach
        @if ($slots)
            <section class="wk-block" aria-label="Equipment by slot">
                <div class="wk-block-head"><h2>Equipment by slot</h2></div>
                <ul class="wk-pagelist wk-pagelist-compact">
                    @foreach ($slots as $slot => $count)
                        <li><a href="{{ route('wiki.list.slot', \App\Services\Wiki\WikiLists::slotParam($slot)) }}">{{ \App\Services\Wiki\WikiFormat::slot($slot) }}</a> <small>{{ number_format($count) }}</small></li>
                    @endforeach
                </ul>
            </section>
        @endif
    </div>
    <p class="wk-footnote">Lists are built from the game data and update with every import. Editors can put one on a page with <code>&#123;&#123;list name=pets&#125;&#125;</code> or <code>&#123;&#123;list slot=ring&#125;&#125;</code>.</p>
@endif
