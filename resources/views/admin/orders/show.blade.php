@extends('admin.layout')

@section('title', 'Order Details - Aragon RSPS Admin')

@section('content')
<div class="space-y-6">
    <!-- Header -->
    <div class="flex justify-between items-center">
        <div>
            <h2 class="text-3xl font-bold text-dragon-red dragon-text-glow">
                Order #{{ $order->id }}
            </h2>
            <p class="text-dragon-silver-dark mt-2">Order details and timeline</p>
        </div>
        <div class="flex space-x-4">
            <button onclick="document.getElementById('disputeModal').classList.remove('hidden')"
                    class="inline-flex items-center py-2 px-4 rounded-lg font-medium bg-yellow-600 hover:bg-yellow-500 text-white transition-colors">
                <i class="fas fa-file-pdf mr-2"></i>
                Generate Dispute Response
            </button>
            <a href="{{ route('admin.orders.events', $order->id) }}" 
               class="gradient-red py-2 px-4 rounded-lg font-medium">
                View Timeline
            </a>
            <a href="{{ route('admin.orders.index') }}" 
               class="bg-dragon-border hover:bg-dragon-silver-dark py-2 px-4 rounded-lg font-medium">
                Back to Orders
            </a>
        </div>
    </div>

    {{-- ── Dispute Response Modal ──────────────────────────── --}}
    <div id="disputeModal" class="hidden fixed inset-0 z-50 flex items-center justify-center bg-black bg-opacity-70">
        <div class="glass-effect border border-dragon-border rounded-xl w-full max-w-lg mx-4 p-6">
            <div class="flex justify-between items-center mb-5">
                <h3 class="text-xl font-bold text-dragon-red">
                    <i class="fas fa-file-pdf mr-2"></i>Generate PayPal Dispute Response
                </h3>
                <button onclick="document.getElementById('disputeModal').classList.add('hidden')"
                        class="text-dragon-silver-dark hover:text-dragon-silver text-2xl leading-none">&times;</button>
            </div>

            <p class="text-dragon-silver-dark text-sm mb-5">
                Select the type of claim you are responding to. A professional PDF will be generated
                and downloaded for <span class="text-dragon-silver font-medium">Order #{{ $order->id }}</span>.
            </p>

            <form action="{{ route('admin.orders.dispute-pdf', $order->id) }}" method="POST" target="_blank">
                @csrf
                <div class="mb-4">
                    <label class="block text-sm font-medium text-dragon-silver mb-2">Claim / Dispute Type</label>
                    <select name="claim_type" required
                            class="w-full px-3 py-2 bg-dragon-black border border-dragon-border rounded-md text-dragon-silver focus:ring-2 focus:ring-dragon-red focus:border-transparent">
                        <option value="item_not_received">Item Not Received</option>
                        <option value="unauthorized">Unauthorized Purchase</option>
                        <option value="significantly_not_as_described">Item Significantly Not as Described</option>
                        <option value="duplicate">Duplicate Transaction</option>
                        <option value="subscription_cancelled">Cancelled Subscription / Recurring Charge</option>
                        <option value="general">General Dispute</option>
                    </select>
                </div>

                <div class="grid grid-cols-2 gap-3 mb-4">
                    <div>
                        <label class="block text-sm font-medium text-dragon-silver mb-2">Case ID <span class="text-dragon-silver-dark font-normal">(optional)</span></label>
                        <input type="text" name="case_id" maxlength="64" placeholder="PP-D-12345678"
                               class="w-full px-3 py-2 bg-dragon-black border border-dragon-border rounded-md text-dragon-silver focus:ring-2 focus:ring-dragon-red focus:border-transparent">
                    </div>
                    <div>
                        <label class="block text-sm font-medium text-dragon-silver mb-2">Dispute opened <span class="text-dragon-silver-dark font-normal">(optional)</span></label>
                        <input type="date" name="dispute_date"
                               class="w-full px-3 py-2 bg-dragon-black border border-dragon-border rounded-md text-dragon-silver focus:ring-2 focus:ring-dragon-red focus:border-transparent">
                    </div>
                </div>

                <div class="mb-5">
                    <label class="block text-sm font-medium text-dragon-silver mb-2">
                        Additional Notes <span class="text-dragon-silver-dark font-normal">(optional)</span>
                    </label>
                    <textarea name="notes" rows="3" maxlength="5000"
                              placeholder="Any extra context to include in the document…"
                              class="w-full px-3 py-2 bg-dragon-black border border-dragon-border rounded-md text-dragon-silver focus:ring-2 focus:ring-dragon-red focus:border-transparent resize-none"></textarea>
                </div>

                <div class="flex justify-end space-x-3">
                    <button type="button"
                            onclick="document.getElementById('disputeModal').classList.add('hidden')"
                            class="px-4 py-2 bg-dragon-border hover:bg-dragon-silver-dark text-dragon-silver rounded-lg transition-colors">
                        Cancel
                    </button>
                    <button type="submit"
                            class="inline-flex items-center px-4 py-2 bg-yellow-600 hover:bg-yellow-500 text-white rounded-lg font-medium transition-colors">
                        <i class="fas fa-download mr-2"></i>Download PDF
                    </button>
                </div>
            </form>
        </div>
    </div>

    <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
        <!-- Order Information -->
        <div class="glass-effect rounded-xl p-6 border border-dragon-border">
            <h3 class="text-xl font-bold text-dragon-red mb-4">Order Information</h3>
            <div class="space-y-3">
                <div class="flex justify-between">
                    <span class="text-dragon-silver-dark">Order ID:</span>
                    <span class="text-dragon-silver font-medium">#{{ $order->id }}</span>
                </div>
                <div class="flex justify-between">
                    <span class="text-dragon-silver-dark">Username:</span>
                    <span class="text-dragon-silver font-medium">{{ $order->username }}</span>
                </div>
                <div class="flex justify-between">
                    <span class="text-dragon-silver-dark">Server ID:</span>
                    <span class="text-dragon-silver font-medium">{{ $order->server_id ?? 'N/A' }}</span>
                </div>
                <div class="flex justify-between">
                    <span class="text-dragon-silver-dark">Payment Method:</span>
                    <span class="text-dragon-silver font-medium capitalize">{{ $order->payment_method }}</span>
                </div>
                <div class="flex justify-between">
                    <span class="text-dragon-silver-dark">Payment ID:</span>
                    <span class="text-dragon-silver font-medium text-sm break-all">{{ $order->payment_id ?? 'N/A' }}</span>
                </div>
                @if($order->paypal_capture_id)
                <div class="flex justify-between">
                    <span class="text-dragon-silver-dark">PayPal Capture ID:</span>
                    <span class="text-dragon-silver font-medium text-sm break-all">{{ $order->paypal_capture_id }}</span>
                </div>
                @endif
                <div class="flex justify-between">
                    <span class="text-dragon-silver-dark">Amount:</span>
                    <span class="text-dragon-silver font-medium">${{ number_format($order->amount, 2) }} {{ $order->currency }}</span>
                </div>
                @if ($order->hasDiscount())
                <div class="flex justify-between">
                    <span class="text-dragon-silver-dark">Sale discount:</span>
                    <span class="text-amber-400 font-medium text-right">
                        -${{ number_format($order->discount_amount, 2) }}
                        <span class="text-dragon-silver-dark">(full price ${{ number_format($order->original_amount, 2) }})</span>
                        @if ($order->sale)
                            <br><a href="{{ route('admin.sales.edit', $order->sale_id) }}" class="text-xs underline">{{ $order->sale->name }}</a>{{ $order->sale->trashed() ? ' (deleted)' : '' }}
                        @endif
                    </span>
                </div>
                @endif
                <div class="flex justify-between">
                    <span class="text-dragon-silver-dark">Status:</span>
                    <span class="px-3 py-1 rounded-full text-xs font-medium
                        @if($order->status === 'paid') bg-green-600 text-green-100
                        @elseif($order->status === 'pending') bg-yellow-600 text-yellow-100
                        @elseif($order->status === 'failed') bg-red-600 text-red-100
                        @elseif($order->status === 'refunded') bg-orange-600 text-orange-100
                        @else bg-gray-600 text-gray-100
                        @endif">
                        {{ ucfirst($order->status) }}
                    </span>
                </div>
                <div class="flex justify-between">
                    <span class="text-dragon-silver-dark">Claim State:</span>
                    @php
                        $claimState = $order->claim_state;
                        $badgeClass = match($claimState) {
                            'fully_claimed' => 'bg-green-600 text-green-100',
                            'partially_claimed' => 'bg-yellow-600 text-yellow-100',
                            'unclaimed' => 'bg-gray-600 text-gray-100',
                            'no_items' => 'bg-red-600 text-red-100',
                            default => 'bg-gray-600 text-gray-100'
                        };
                    @endphp
                    <span class="px-3 py-1 rounded-full text-xs font-medium {{ $badgeClass }}">
                        {{ str_replace('_', ' ', ucfirst($claimState)) }}
                    </span>
                </div>
                <div class="flex justify-between">
                    <span class="text-dragon-silver-dark">Created:</span>
                    <span class="text-dragon-silver font-medium">{{ $order->created_at->format('Y-m-d H:i:s') }}</span>
                </div>
                <div class="flex justify-between">
                    <span class="text-dragon-silver-dark">Checkout IP:</span>
                    <span class="text-dragon-silver font-medium text-right" @if ($order->checkout_user_agent) title="{{ $order->checkout_user_agent }}" @endif>{{ $order->checkout_ip ?? 'Not recorded' }}</span>
                </div>
                <div class="flex justify-between">
                    <span class="text-dragon-silver-dark">Terms accepted:</span>
                    <span class="text-dragon-silver font-medium text-right">
                        @if ($order->terms_accepted_at)
                            {{ $order->terms_accepted_at->format('Y-m-d H:i:s') }} <span class="text-dragon-silver-dark text-xs">(version {{ $order->terms_version }})</span>
                        @else
                            <span class="text-dragon-silver-dark">Not recorded (orders before 2026-11-28)</span>
                        @endif
                    </span>
                </div>
                <div class="flex justify-between">
                    <span class="text-dragon-silver-dark">Updated:</span>
                    <span class="text-dragon-silver font-medium">{{ $order->updated_at->format('Y-m-d H:i:s') }}</span>
                </div>
            </div>
        </div>

        <!-- Order Items -->
        <div class="glass-effect rounded-xl p-6 border border-dragon-border">
            <h3 class="text-xl font-bold text-dragon-red mb-4">Order Items</h3>
            @if($order->orderItems->count() > 0)
                <div class="space-y-3">
                    @foreach($order->orderItems as $item)
                        <div class="bg-dragon-surface rounded-lg p-4 border border-dragon-border">
                            <div class="flex justify-between items-start mb-2">
                                <h4 class="font-medium text-dragon-silver">{{ $item->product_name }}</h4>
                                <span class="px-2 py-1 rounded text-xs font-medium
                                    {{ $item->claimed ? 'bg-green-600 text-green-100' : 'bg-gray-600 text-gray-100' }}">
                                    {{ $item->claimed ? 'Claimed' : 'Unclaimed' }}
                                </span>
                            </div>
                            <div class="grid grid-cols-3 gap-4 text-sm">
                                <div>
                                    <span class="text-dragon-silver-dark">Price:</span>
                                    <span class="text-dragon-silver ml-2">${{ number_format($item->price, 2) }}</span>
                                    @if ($item->original_price !== null && (float) $item->original_price > (float) $item->price)
                                        <span class="text-xs text-dragon-silver-dark line-through ml-1">${{ number_format($item->original_price, 2) }}</span>
                                        <span class="text-xs text-amber-400">-{{ rtrim(rtrim(number_format($item->discount_percent, 2), '0'), '.') }}%</span>
                                    @endif
                                </div>
                                <div>
                                    <span class="text-dragon-silver-dark">Qty Units:</span>
                                    <span class="text-dragon-silver ml-2">{{ $item->qty_units }}</span>
                                </div>
                                <div>
                                    <span class="text-dragon-silver-dark">Total Qty:</span>
                                    <span class="text-dragon-silver ml-2">{{ $item->total_qty }}</span>
                                </div>
                            </div>
                        </div>
                    @endforeach
                </div>
            @else
                <div class="text-center text-dragon-silver-dark py-8">
                    No items found for this order
                </div>
            @endif
        </div>
    </div>

    <!-- Recent Events Preview -->
    @if($order->events->count() > 0)
    <div class="glass-effect rounded-xl p-6 border border-dragon-border">
        <div class="flex justify-between items-center mb-4">
            <h3 class="text-xl font-bold text-dragon-red">Recent Events</h3>
            <a href="{{ route('admin.orders.events', $order->id) }}" 
               class="text-blue-400 hover:text-blue-300">View Full Timeline</a>
        </div>
        <div class="space-y-3">
            @foreach($order->events()->latest()->take(5)->get() as $event)
                <div class="flex items-center space-x-4 p-3 bg-dragon-surface rounded-lg border border-dragon-border">
                    <div class="w-3 h-3 rounded-full
                        @if($event->status === 'paid') bg-green-500
                        @elseif($event->status === 'pending') bg-yellow-500
                        @elseif($event->status === 'failed') bg-red-500
                        @elseif($event->status === 'refunded') bg-orange-500
                        @else bg-gray-500
                        @endif">
                    </div>
                    <div class="flex-1">
                        <div class="flex justify-between items-center">
                            <span class="text-dragon-silver font-medium">
                                {{ str_replace(['_', ':'], [' ', ' '], ucwords(strtolower($event->event_type))) }}
                            </span>
                            <span class="text-sm text-dragon-silver-dark">{{ $event->created_at->format('M j, H:i') }}</span>
                        </div>
                        <span class="px-2 py-1 rounded text-xs font-medium
                            @if($event->status === 'paid') bg-green-600 text-green-100
                            @elseif($event->status === 'pending') bg-yellow-600 text-yellow-100
                            @elseif($event->status === 'failed') bg-red-600 text-red-100
                            @elseif($event->status === 'refunded') bg-orange-600 text-orange-100
                            @else bg-gray-600 text-gray-100
                            @endif">
                            {{ ucfirst($event->status) }}
                        </span>
                    </div>
                </div>
            @endforeach
        </div>
    </div>
    @endif
</div>
@endsection