{{-- Order items for the Reforged payment pages. Needs $order (with items.product). $mode: 'success' | 'cancel'. --}}
@php
    $mode = $mode ?? 'success';
    $sprite = fn ($id) => asset('assets/items/' . $id . '.png');
    $missing = "this.replaceWith(Object.assign(document.createElement('i'), {className: 'fas fa-gem rf-slot-missing'}))";
@endphp

<section class="rf-panel rf-order-items" aria-labelledby="rf-order-items-title">
    <div class="rf-panel-head">
        <h2 class="rf-panel-title" id="rf-order-items-title"><i class="fas fa-box-open"></i> {{ $mode === 'cancel' ? 'Cancelled items' : 'Your items' }}</h2>
        <span class="rf-tag">{{ $order->items->count() }} {{ \Illuminate\Support\Str::plural('item', $order->items->count()) }}</span>
    </div>

    @forelse ($order->items as $item)
        @php $bundle = $item->product && $item->product->bundleItems && $item->product->bundleItems->count() ? $item->product->bundleItems : null; @endphp
        <div class="rf-order-item">
            <span class="rf-slot">
                @if ($item->product)
                    <img src="{{ $sprite($item->product->item_id) }}" alt="" width="32" height="32" onerror="{{ $missing }}">
                @else
                    <i class="fas fa-gem rf-slot-missing"></i>
                @endif
            </span>
            <div class="rf-order-item-main">
                <b>{{ $item->product_name }}</b>
                @if ($bundle)
                    <small>Bundle with {{ $bundle->count() }} {{ \Illuminate\Support\Str::plural('item', $bundle->count()) }}:</small>
                    <div class="rf-order-bundle">
                        @foreach ($bundle as $bundleItem)
                            <span class="rf-slot rf-slot-sm" title="Item {{ $bundleItem->item_id }} x{{ number_format($bundleItem->qty_unit) }}">
                                <img src="{{ $sprite($bundleItem->item_id) }}" alt="Item {{ $bundleItem->item_id }}" width="32" height="32" onerror="{{ $missing }}">
                                <em>{{ $bundleItem->qty_unit >= 1000 ? number_format($bundleItem->qty_unit / 1000, $bundleItem->qty_unit % 1000 ? 1 : 0) . 'K' : $bundleItem->qty_unit }}</em>
                            </span>
                        @endforeach
                    </div>
                @elseif ($item->product)
                    <small>Item ID {{ $item->product->item_id }}</small>
                @endif
            </div>
            <div class="rf-order-item-qty">{{ $item->qty_units }}x</div>
            <div class="rf-order-item-price">${{ number_format($item->price, 2) }}</div>
            <div class="rf-order-item-status">
                @if ($mode === 'cancel')
                    <span class="rf-tag rf-tag-crimson">Cancelled</span>
                @elseif ($item->claimed)
                    <span class="rf-tag rf-tag-green"><i class="fas fa-check"></i> Claimed</span>
                @elseif ($order->status === 'paid')
                    <span class="rf-tag rf-tag-gold">Ready to claim</span>
                @else
                    <span class="rf-tag">Awaiting payment</span>
                @endif
            </div>
        </div>
    @empty
        <div class="rf-empty"><i class="fas fa-box-open"></i>No items on this order.</div>
    @endforelse

    <div class="rf-order-total">
        <span>Total</span>
        <b>${{ number_format($order->amount, 2) }} <small>{{ $order->currency ?? 'USD' }}</small></b>
    </div>
</section>
