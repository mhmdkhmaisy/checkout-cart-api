{{-- Item sprite in an inventory-style slot. $itemId, optional $name. Placeholder when the sprite isn't exported yet. --}}
@php $iconUrl = \App\Services\Wiki\WikiFormat::icon((int) $itemId); @endphp
<span class="wk-slot{{ $iconUrl ? '' : ' is-missing' }}">
    @if ($iconUrl)
        <img src="{{ $iconUrl }}" alt="{{ $name ?? '' }}" width="32" height="32" loading="lazy">
    @else
        <i class="fas fa-cube" aria-hidden="true"></i>
    @endif
</span>
