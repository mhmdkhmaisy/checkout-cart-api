{{-- Page view tabs (right side of the wiki top bar). $tabs: [['label' => .., 'url' => ..|null, 'active' => bool, 'icon' => ..?], ...] --}}
@foreach ($tabs as $tab)
    @continue(!$tab)
    @if (!empty($tab['active']) || empty($tab['url']))
        <span class="wk-ptab {{ !empty($tab['active']) ? 'is-active' : '' }}">@if (!empty($tab['icon']))<i class="fas fa-{{ $tab['icon'] }}" aria-hidden="true"></i> @endif{{ $tab['label'] }}</span>
    @else
        <a href="{{ $tab['url'] }}" class="wk-ptab">@if (!empty($tab['icon']))<i class="fas fa-{{ $tab['icon'] }}" aria-hidden="true"></i> @endif{{ $tab['label'] }}</a>
    @endif
@endforeach
