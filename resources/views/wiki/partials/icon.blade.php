{{-- Item picture in an inventory-style slot. $itemId, optional $name. The 32x32 inventory sprite when there is one,
     otherwise the small render (smooth, not pixelated), otherwise a placeholder. --}}
@php
    $F = \App\Services\Wiki\WikiFormat::class;
    $iconUrl = $F::icon((int) $itemId);
    $renderUrl = $iconUrl ? null : $F::smallRender((int) $itemId);
@endphp
<span class="wk-slot{{ $iconUrl || $renderUrl ? '' : ' is-missing' }}{{ $renderUrl ? ' is-render' : '' }}">
    @if ($iconUrl)
        <img src="{{ $iconUrl }}" alt="{{ $name ?? '' }}" width="32" height="32" loading="lazy">
    @elseif ($renderUrl)
        <img src="{{ $renderUrl }}" alt="{{ $name ?? '' }}" width="32" height="32" loading="lazy" decoding="async">
    @else
        <i class="fas fa-cube" aria-hidden="true"></i>
    @endif
</span>
