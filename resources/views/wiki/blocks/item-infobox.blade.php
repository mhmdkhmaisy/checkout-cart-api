{{-- Item infobox. $item (WikiItem) --}}
@php $F = \App\Services\Wiki\WikiFormat::class; @endphp
<aside class="wk-infobox" aria-label="{{ $item->name }} details">
    @if ($render = $F::render('item', $item->item_id))
        <div class="wk-infobox-icon wk-infobox-render"><img src="{{ $render }}" alt="{{ $item->name }}" loading="lazy" decoding="async"></div>
    @else
    <div class="wk-infobox-icon">@include('wiki.partials.icon', ['itemId' => $item->item_id, 'name' => $item->name])</div>
    @endif
    <div class="wk-infobox-title">{{ $item->name }}</div>
    @if ($item->description)
        <div class="wk-infobox-examine">&ldquo;{{ $item->description }}&rdquo;</div>
    @endif
    <dl>
        @if ($item->isPet())
            <dt>Type</dt><dd>Pet</dd>
        @elseif ($item->slot)
            <dt>Worn</dt><dd>{{ $F::slot($item->slot) }}{{ $item->two_handed ? ', two-handed' : '' }}</dd>
        @endif
        @if ($item->is_weapon && $item->attack_speed > 0)
            <dt>Attack speed</dt><dd>{{ $F::ticks($item->attack_speed) }}</dd>
        @endif
        <dt>Tradeable</dt><dd>{{ $item->tradeable ? 'Yes' : 'No' }}</dd>
        <dt>Stackable</dt><dd>{{ $item->stackable ? 'Yes' : 'No' }}</dd>
        @if ($item->is_bond)
            <dt>Bond</dt><dd>Yes</dd>
        @endif
        @foreach ($item->requirements ?? [] as $skill => $level)
            <dt>Requires</dt><dd>{{ $level }} {{ ucfirst(strtolower(str_replace('_', ' ', $skill))) }}</dd>
        @endforeach
        <dt>Item id</dt><dd>{{ $item->item_id }}</dd>
        @if ($special = $F::specialStats($item))
            <dt class="wk-infobox-group">Bonuses</dt>
            @foreach ($special as $label => [$value, $icon, $hint, $tone])
                <dt class="wk-infobox-perk {{ $tone }}" title="{{ $hint }}"><i class="fas fa-{{ $icon }}" aria-hidden="true"></i> {{ $label }}</dt>
                <dd class="wk-infobox-perk {{ $tone }}" title="{{ $hint }}">{{ $value }}</dd>
            @endforeach
        @endif
    </dl>
</aside>
