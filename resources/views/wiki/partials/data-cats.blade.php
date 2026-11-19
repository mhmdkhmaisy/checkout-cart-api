{{-- Category links for an NPC or item, from the game data: the lists it appears in. $npc or $item, optional $inline
     (continues a line that already has a label). --}}
@php
    $L = \App\Services\Wiki\WikiLists::class;
    $links = [];
    if (isset($npc)) {
        if ($npc->category && isset($L::CATEGORY_LISTS[$npc->category])) {
            $key = $L::CATEGORY_LISTS[$npc->category];
            $links[$L::LISTS[$key][0]] = route('wiki.list', $key);
        }
        if ($npc->slayer_level > 0) {
            $links['Slayer monsters'] = route('wiki.list', 'slayer');
        }
        if (!$links) {
            $links['Monsters'] = route('wiki.lists');
        }
    } elseif (isset($item)) {
        if ($item->slot === 'PET') {
            $links['Pets'] = route('wiki.list', 'pets');
        } elseif ($item->slot) {
            $links[\App\Services\Wiki\WikiFormat::slot($item->slot) . ' items'] = route('wiki.list.slot', $L::slotParam($item->slot));
        }
        if ($item->is_bond) {
            $links['Bonds'] = route('wiki.list', 'bonds');
        }
        if (!$links) {
            $links['Items'] = route('wiki.lists');
        }
    }
@endphp
@if ($links)
    @if (!empty($inline)) <span class="wk-catlinks-sep" aria-hidden="true">|</span> @endif
    <span class="wk-catlinks-label">Lists:</span>
    @foreach ($links as $label => $url)
        <a href="{{ $url }}">{{ $label }}</a>@unless ($loop->last) <span class="wk-catlinks-sep" aria-hidden="true">|</span> @endunless
    @endforeach
@endif
