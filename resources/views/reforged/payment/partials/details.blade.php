{{-- Order details panel for the Reforged payment pages. Needs $order. --}}
@php
    $statusTag = match ($order->status) {
        'paid' => ['rf-tag-green', 'fa-check-circle', 'Paid'],
        'pending' => ['rf-tag-gold', 'fa-clock', 'Pending'],
        'failed', 'cancelled' => ['rf-tag-crimson', 'fa-times-circle', ucfirst($order->status)],
        default => ['', 'fa-circle-info', ucfirst($order->status)],
    };
@endphp

<section class="rf-panel" aria-labelledby="rf-order-details-title">
    <div class="rf-panel-head">
        <h2 class="rf-panel-title" id="rf-order-details-title"><i class="fas fa-receipt"></i> Order #{{ $order->id }}</h2>
        <span class="rf-tag {{ $statusTag[0] }}"><i class="fas {{ $statusTag[1] }}"></i> {{ $statusTag[2] }}</span>
    </div>
    <dl class="rf-order-details">
        <div><dt>Username</dt><dd>{{ $order->username }}</dd></div>
        <div><dt>Payment method</dt><dd>{{ $order->payment_method === 'paypal' ? 'PayPal' : ($order->payment_method === 'coinbase' ? 'Coinbase (crypto)' : ucfirst($order->payment_method)) }}</dd></div>
        <div><dt>Total</dt><dd>${{ number_format($order->amount, 2) }} {{ $order->currency ?? 'USD' }}</dd></div>
        <div><dt>Order date</dt><dd>{{ $order->created_at->format('M j, Y g:i A') }}</dd></div>
        @if ($order->payment_id)
            <div class="rf-order-details-wide"><dt>Payment ID</dt><dd><code class="rf-code">{{ $order->payment_id }}</code></dd></div>
        @endif
    </dl>
</section>
