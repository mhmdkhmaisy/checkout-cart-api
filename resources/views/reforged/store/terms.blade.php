@extends('layouts.public')

{{-- Aragon Reforged store terms. The legal text is copied word for word from store/terms.blade.php (only restyled);
     keep both in sync when the terms change. --}}

@section('title', 'Store Terms - Aragon Reforged')
@section('description', 'Terms and conditions for purchases in the Aragon store.')

@php
    $toc = [
        'introduction' => 'Introduction',
        'acceptance' => 'Acceptance of Terms',
        'purchases' => 'Virtual Purchases',
        'refund-policy' => 'Refund Policy',
        'account' => 'Account Responsibility',
        'prohibited' => 'Prohibited Activities',
        'termination' => 'Account Termination',
        'liability' => 'Limitation of Liability',
        'changes' => 'Changes to Terms',
        'contact' => 'Contact Information',
    ];
@endphp

@section('hero')
<section class="rf-pagehead">
    <div class="rf-wrap">
        <div class="rf-pagehead-kicker">Store terms</div>
        <h1>Terms &amp; Conditions</h1>
        <p>Please read these terms before making a purchase.</p>
    </div>
</section>
@endsection

@section('content')
<div class="rf-terms-layout">
    <aside class="rf-terms-aside">
        <details class="rf-panel rf-toc" id="rf-toc" open>
            <summary><i class="fas fa-list-ul"></i> Contents</summary>
            <nav aria-label="Terms sections">
                @foreach ($toc as $id => $label)
                    <a href="#{{ $id }}" class="rf-toc-link" data-rf-toc="{{ $id }}"><span>{{ $loop->iteration }}</span> {{ $label }}</a>
                @endforeach
            </nav>
        </details>
        <a href="{{ route('store.index') }}" class="rf-btn rf-btn-steel rf-btn-sm rf-terms-back"><i class="fas fa-arrow-left"></i> Back to store</a>
    </aside>

    <article class="rf-panel rf-terms">
        <div class="rf-terms-body">
            <section id="introduction">
                            <h2>1. Introduction</h2>
                            <p>Welcome to Aragon RSPS ("the Server"). By accessing or using our services, including our website and game server, you agree to be bound by these Terms and Conditions. Please read them carefully before making any purchases or using our services.</p>
                            <p>Aragon RSPS is a private RuneScape server operated independently and is not affiliated with, endorsed by, or associated with Jagex Ltd. or RuneScape®.</p>
                        </section>

                        <section id="acceptance">
                            <h2>2. Acceptance of Terms</h2>
                            <p>By creating an account, making a purchase, or using any part of our service, you acknowledge that you have read, understood, and agree to be bound by these Terms and Conditions and our Privacy Policy.</p>
                            <p>If you do not agree to these terms, you must not use our services or make any purchases.</p>
                        </section>

                        <section id="purchases">
                            <h2>3. Virtual Purchases & Digital Goods</h2>

                            <h3>3.1 Virtual Items</h3>
                            <p>All items, currency, and services available for purchase in our store are virtual goods that exist solely within the Aragon RSPS game environment. These items have no real-world monetary value and cannot be exchanged for cash or real-world goods.</p>

                            <h3>3.2 Payment Processing</h3>
                            <p>We accept payments through authorized payment processors including PayPal and Coinbase. By making a purchase, you agree to the terms and conditions of the respective payment provider.</p>

                            <h3>3.3 Delivery</h3>
                            <p>Virtual items are typically delivered to your in-game account within 24 hours of payment confirmation. In rare cases, delivery may take up to 48 hours. If you do not receive your items within this timeframe, please contact our support team.</p>

                            <h3>3.4 Pricing</h3>
                            <p>All prices are listed in USD and are subject to change at any time without prior notice. Prices displayed at the time of purchase are final.</p>
                        </section>

                        <section id="refund-policy">
                            <h2>4. Refund Policy</h2>

                            <div class="rf-terms-callout">
                                <p><strong><i class="fas fa-exclamation-triangle"></i> IMPORTANT: ALL SALES ARE FINAL</strong></p>
                            </div>

                            <h3>4.1 No Refunds</h3>
                            <p>Due to the digital nature of our products and services, <strong>all purchases are final and non-refundable</strong>. We do not offer refunds, exchanges, or store credit under any circumstances, including but not limited to:</p>
                            <ul>
                                <li>Change of mind or buyer's remorse</li>
                                <li>Account suspension or termination due to rule violations</li>
                                <li>Server wipes, resets, or economy changes</li>
                                <li>Loss of items due to gameplay, bugs, or glitches</li>
                                <li>Inability to access the server or your account</li>
                                <li>Dissatisfaction with purchased items or services</li>
                                <li>Technical issues on your end (internet connection, device problems, etc.)</li>
                            </ul>

                            <h3>4.2 Exceptions</h3>
                            <p>The only circumstances under which a refund may be considered are:</p>
                            <ul>
                                <li>Duplicate charges due to payment processing errors (must be reported within 48 hours)</li>
                                <li>Failure to receive purchased items due to our server errors (after exhausting all support options)</li>
                                <li>Unauthorized charges (requires proof and immediate report to support)</li>
                            </ul>

                            <h3>4.3 Chargebacks</h3>
                            <p><strong>WARNING:</strong> Filing a chargeback or dispute without attempting to resolve the issue with our support team will result in immediate and permanent account termination. All items, currency, and progress associated with the account will be forfeited.</p>
                        </section>

                        <section id="account">
                            <h2>5. Account Responsibility</h2>
                            <p>You are solely responsible for:</p>
                            <ul>
                                <li>Maintaining the confidentiality of your account credentials</li>
                                <li>All activities that occur under your account</li>
                                <li>Ensuring your account information is accurate and up-to-date</li>
                                <li>Any purchases made using your account</li>
                            </ul>
                            <p>We are not responsible for any loss or damage resulting from unauthorized access to your account due to your failure to keep your credentials secure.</p>
                        </section>

                        <section id="prohibited">
                            <h2>6. Prohibited Activities</h2>
                            <p>The following activities are strictly prohibited and may result in account termination without refund:</p>
                            <ul>
                                <li>Using third-party software, bots, or macros</li>
                                <li>Real-world trading (RWT) of virtual items or currency</li>
                                <li>Scamming, fraud, or deceptive practices</li>
                                <li>Harassment, hate speech, or abusive behavior</li>
                                <li>Exploiting bugs or glitches for personal gain</li>
                                <li>Sharing or selling accounts</li>
                                <li>Chargebacks or payment fraud</li>
                            </ul>
                        </section>

                        <section id="termination">
                            <h2>7. Account Termination</h2>
                            <p>We reserve the right to suspend or terminate your account at any time, with or without cause, and without prior notice. Reasons for termination may include, but are not limited to:</p>
                            <ul>
                                <li>Violation of these Terms and Conditions</li>
                                <li>Violation of server rules or policies</li>
                                <li>Fraudulent activity or chargebacks</li>
                                <li>Abusive or disruptive behavior</li>
                            </ul>
                            <p><strong>No refunds will be issued for terminated accounts, regardless of the reason for termination.</strong></p>
                        </section>

                        <section id="liability">
                            <h2>8. Limitation of Liability</h2>
                            <p>Aragon RSPS and its operators shall not be liable for:</p>
                            <ul>
                                <li>Any loss of virtual items, currency, or account progress</li>
                                <li>Server downtime, maintenance, or technical issues</li>
                                <li>Changes to game mechanics, items, or economy</li>
                                <li>Any indirect, incidental, or consequential damages</li>
                                <li>Loss of profits or revenue</li>
                            </ul>
                            <p>Our maximum liability is limited to the amount you paid for the specific purchase in question.</p>
                        </section>

                        <section id="changes">
                            <h2>9. Changes to Terms</h2>
                            <p>We reserve the right to modify these Terms and Conditions at any time. Changes will be effective immediately upon posting to our website. Your continued use of our services after any changes constitutes acceptance of the modified terms.</p>
                            <p>It is your responsibility to review these terms periodically for updates.</p>
                        </section>

                        <section id="contact">
                            <h2>10. Contact Information</h2>
                            <p>If you have any questions about these Terms and Conditions or need support, please contact us:</p>
                            <ul>
                                <li><strong>Discord:</strong> Join our community server</li>
                                <li><strong>In-Game:</strong> Contact a staff member</li>
                                <li><strong>Support Ticket:</strong> Submit through our website</li>
                            </ul>
                            <p>
                                By using our services, you acknowledge that you have read and understood these Terms and Conditions and agree to be bound by them.
                            </p>
                        </section>
        </div>
    </article>
</div>
@endsection

@push('scripts')
<script>
(function () {
    var toc = document.getElementById('rf-toc');
    var mq = window.matchMedia('(max-width: 900px)');
    function syncOpen() { toc.open = !mq.matches; }
    syncOpen();
    mq.addEventListener('change', syncOpen);

    var links = document.querySelectorAll('[data-rf-toc]');
    links.forEach(function (link) {
        link.addEventListener('click', function () { if (mq.matches) toc.open = false; });
    });

    var sections = document.querySelectorAll('.rf-terms-body section[id]');
    function update() {
        var current = sections[0] ? sections[0].id : '';
        sections.forEach(function (s) { if (s.getBoundingClientRect().top < 140) current = s.id; });
        links.forEach(function (l) { l.classList.toggle('is-active', l.getAttribute('data-rf-toc') === current); });
    }
    window.addEventListener('scroll', update, { passive: true });
    update();
})();
</script>
@endpush
