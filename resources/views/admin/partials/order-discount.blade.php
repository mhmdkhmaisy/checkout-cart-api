{{-- Discount line under an order amount (store sales, docs/discounts-plan.md). Needs $order; optional $compact. --}}
@if ($order && (float) $order->discount_amount > 0)
    <div class="text-xs mt-0.5 {{ !empty($compact) ? '' : 'flex flex-wrap items-center gap-1' }}" title="Full price ${{ number_format($order->original_amount, 2) }}, {{ $order->sale?->name ?? 'sale' }}">
        <span class="inline-flex items-center px-1.5 py-0.5 rounded bg-amber-500 text-black font-bold uppercase tracking-wide text-[10px]"><i class="fas fa-tags mr-1"></i>Sale</span>
        <span class="text-dragon-silver-dark line-through">${{ number_format($order->original_amount, 2) }}</span>
        <span class="text-amber-400">-${{ number_format($order->discount_amount, 2) }}</span>
        @if (empty($compact) && $order->sale)
            <span class="text-dragon-silver-dark">· {{ $order->sale->name }}</span>
        @endif
    </div>
@endif
