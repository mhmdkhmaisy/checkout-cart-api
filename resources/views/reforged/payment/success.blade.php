@extends('layouts.public')

{{-- Aragon Reforged payment success page. Same data as payment/success.blade.php (PaymentController@success):
     $order (with items.product, or null), $error, $trackerUrl (Coinbase only). Read-only: this page changes nothing. --}}

@section('title', 'Order ' . ($order ? '#' . $order->id : 'not found') . ' - Aragon Reforged')

@php
    $paid = $order && $order->status === 'paid';
    $pending = $order && $order->status === 'pending';
    $allClaimed = $order && $order->items->count() && $order->items->every(fn ($i) => $i->claimed);
    $provider = $order && $order->payment_method === 'coinbase' ? 'Coinbase' : 'PayPal';
@endphp

@section('hero')
<section class="rf-pagehead rf-payhead {{ $error ? 'is-error' : ($pending ? 'is-pending' : 'is-ok') }}">
    <div class="rf-wrap rf-payhead-inner">
        <span class="rf-payhead-seal" aria-hidden="true">
            <i class="fas {{ $error ? 'fa-question' : ($pending ? 'fa-hourglass-half' : 'fa-check') }}"></i>
        </span>
        <div>
            @if ($error)
                <div class="rf-pagehead-kicker">Order lookup</div>
                <h1>Order not found</h1>
                <p>We couldn't find this order. If you were charged, contact support with your PayPal or Coinbase receipt and we'll sort it out.</p>
            @elseif ($pending)
                <div class="rf-pagehead-kicker">Order #{{ $order->id }}</div>
                <h1>Order received</h1>
                <p>Thanks, {{ $order->username }}! We're waiting for {{ $provider }} to confirm your payment.
                    {{ $provider === 'PayPal' ? 'This usually takes a few minutes.' : 'Blockchain confirmation can take up to 15 minutes.' }}</p>
            @else
                <div class="rf-pagehead-kicker">Order #{{ $order->id }}</div>
                <h1>Thank you, {{ $order->username }}!</h1>
                <p>Your order is complete. Log in and type <code>::claimdonation</code> to receive your items.</p>
            @endif
        </div>
    </div>
</section>
@endsection

@section('content')
@if ($error)
    <div class="rf-panel rf-pay-help">
        <h2>Need help?</h2>
        <p>Send us your order details and we'll look into it.</p>
        <div class="rf-hero-actions">
            <a href="mailto:support@aragon-rsps.com" class="rf-btn rf-btn-primary"><i class="fas fa-envelope"></i> Email support</a>
            <a href="{{ config('services.discord.invite_url', '#') }}" target="_blank" rel="noopener" class="rf-btn rf-btn-steel"><i class="fab fa-discord"></i> Discord</a>
            <a href="{{ route('store.index') }}" class="rf-btn rf-btn-steel"><i class="fas fa-store"></i> Back to store</a>
        </div>
    </div>
@else
    <ol class="rf-paysteps" aria-label="Order progress">
        <li class="is-done"><span><i class="fas fa-check"></i></span> Order placed</li>
        <li class="{{ $paid ? 'is-done' : 'is-current' }}"><span><i class="fas {{ $paid ? 'fa-check' : 'fa-hourglass-half' }}"></i></span> {{ $paid ? 'Payment confirmed' : 'Confirming payment' }}</li>
        <li class="{{ $allClaimed ? 'is-done' : ($paid ? 'is-current' : '') }}"><span><i class="fas {{ $allClaimed ? 'fa-check' : 'fa-gift' }}"></i></span> {{ $allClaimed ? 'Claimed in game' : 'Claim in game' }}</li>
    </ol>

    <div class="rf-vote-layout rf-pay-layout">
        <div>
            @if ($paid && !$allClaimed)
                <section class="rf-panel rf-claim">
                    <span class="rf-slot"><img src="{{ asset('assets/items/6503.png') }}" alt="" width="32" height="32"></span>
                    <div>
                        <h2>Claim your items</h2>
                        <ol>
                            <li>Log in as <b>{{ $order->username }}</b></li>
                            <li>Type <code class="rf-code">::claimdonation</code> in the chat</li>
                            <li>Your items go straight to your inventory</li>
                        </ol>
                    </div>
                </section>
            @elseif ($pending)
                <div class="rf-alert rf-alert-warning rf-pay-alert"><i class="fas fa-hourglass-half"></i> Waiting for {{ $provider }} to confirm your payment. Your items can be claimed once it's confirmed.</div>
            @endif

            @include('reforged.payment.partials.items', ['order' => $order, 'mode' => 'success'])
        </div>

        <aside class="rf-home-side">
            @include('reforged.payment.partials.details', ['order' => $order])

            @if ($order->payment_method === 'coinbase' && isset($trackerUrl))
                <section class="rf-panel rf-pay-side">
                    <h3><i class="fab fa-bitcoin"></i> Track your crypto payment</h3>
                    <p>Check the payment status directly on Coinbase Commerce.</p>
                    <a href="{{ $trackerUrl }}" target="_blank" rel="noopener" class="rf-btn rf-btn-steel rf-btn-sm"><i class="fas fa-external-link-alt"></i> Open Coinbase</a>
                </section>
            @endif

            <section class="rf-panel rf-pay-side rf-pay-actions">
                <a href="{{ route('payment.download-pdf', $order->id) }}" class="rf-btn rf-btn-primary"><i class="fas fa-file-pdf"></i> Download receipt</a>
                <button type="button" onclick="window.print()" class="rf-btn rf-btn-steel"><i class="fas fa-print"></i> Print</button>
                <a href="{{ route('store.index') }}" class="rf-btn rf-btn-steel"><i class="fas fa-store"></i> Back to store</a>
            </section>

            <section class="rf-panel rf-pay-side">
                <h3><i class="fas fa-life-ring"></i> Need help?</h3>
                <p>Questions about your order or trouble claiming? We're here to help.</p>
                <div class="rf-pay-links">
                    <a href="mailto:support@aragon-rsps.com"><i class="fas fa-envelope"></i> Email support</a>
                    <a href="{{ config('services.discord.invite_url', '#') }}" target="_blank" rel="noopener"><i class="fab fa-discord"></i> Discord</a>
                </div>
            </section>
        </aside>
    </div>
@endif
@endsection
