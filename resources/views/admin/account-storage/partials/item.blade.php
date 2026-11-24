{{-- One item cell: sprite (if any), name from the wiki data at grant time, id. Needs $row and $icons. --}}
<div class="flex items-center gap-2">
    @if(!empty($icons[$row->item_id]))
        <img src="{{ $icons[$row->item_id] }}" alt="" class="w-8 h-8 object-contain" style="image-rendering: pixelated" loading="lazy">
    @endif
    <div>
        <div class="text-dragon-silver">{{ $row->item_name ?: 'Item ' . $row->item_id }}</div>
        <div class="text-xs text-dragon-silver-dark">id {{ $row->item_id }}</div>
    </div>
</div>
