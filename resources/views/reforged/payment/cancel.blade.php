@extends('layouts.public')

{{-- Aragon Reforged payment cancelled page. Same data as payment/cancel.blade.php (PaymentController@cancel):
     $order (or null), $error. Note: the controller marks a pending order as failed before this renders. --}}

@section('title', 'Payment cancelled - Aragon Reforged')

@section('hero')
<section class="rf-pagehead rf-payhead is-cancel">
    <div class="rf-wrap rf-payhead-inner">
        <span class="rf-payhead-seal" aria-hidden="true"><i class="fas fa-times"></i></span>
        <div>
            <div class="rf-pagehead-kicker">{{ $order ? 'Order #' . $order->id : 'Checkout' }}</div>
            <h1>Payment cancelled</h1>
            <p>Your payment was cancelled and no charges were made. Nothing will be delivered for this order.</p>
        </div>
    </div>
</section>
@endsection

@section('content')
@if ($error)
    <div class="rf-alert rf-alert-error rf-pay-alert"><i class="fas fa-exclamation-circle"></i> We couldn't find this order. If you believe this is an error, contact support.</div>
@endif

<div class="rf-vote-layout rf-pay-layout">
    <div>
        @if ($order)
            @include('reforged.payment.partials.items', ['order' => $order, 'mode' => 'cancel'])
        @endif

        <section class="rf-panel rf-pay-next">
            <div class="rf-panel-head"><h2 class="rf-panel-title"><i class="fas fa-route"></i> What's next?</h2></div>
            <div class="rf-panel-body">
                <ul class="rf-pay-list">
                    <li><i class="fas fa-store"></i> You can try again any time from the store.</li>
                    <li><i class="fas fa-shield-halved"></i> No charges were made to your payment method.</li>
                    <li><i class="fas fa-life-ring"></i> Had a problem during checkout? Contact support and we'll help.</li>
                </ul>
                <a href="{{ route('store.index') }}" class="rf-btn rf-btn-primary"><i class="fas fa-store"></i> Return to store</a>
            </div>
        </section>
    </div>

    <aside class="rf-home-side">
        @if ($order)
            @include('reforged.payment.partials.details', ['order' => $order])
        @endif

        <section class="rf-panel rf-pay-side">
            <h3><i class="fas fa-life-ring"></i> Need help?</h3>
            <p>Issues during checkout or questions about our products? We're here to help.</p>
            <div class="rf-pay-links">
                <a href="mailto:support@aragon-rsps.com"><i class="fas fa-envelope"></i> Email support</a>
                <a href="{{ config('services.discord.invite_url', '#') }}" target="_blank" rel="noopener"><i class="fab fa-discord"></i> Discord</a>
            </div>
        </section>
    </aside>
</div>
@endsection
