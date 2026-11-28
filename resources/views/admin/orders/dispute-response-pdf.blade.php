<!DOCTYPE html>
<html>
<head>
    <meta charset="UTF-8">
    <title>{{ $evidence['processor'] }} Dispute Response - Order #{{ $order->id }}</title>
    <style>
        * { box-sizing: border-box; margin: 0; padding: 0; }
        body {
            font-family: Arial, sans-serif;
            font-size: 13px;
            line-height: 1.6;
            color: #1a1a1a;
            background: #ffffff;
            padding: 40px;
        }

        /* ── Header ─────────────────────────────── */
        .header {
            border-bottom: 3px solid #c0392b;
            padding-bottom: 18px;
            margin-bottom: 28px;
        }
        .header-top {
            display: table;
            width: 100%;
        }
        .header-left  { display: table-cell; vertical-align: middle; }
        .header-right { display: table-cell; text-align: right; vertical-align: middle; }
        .brand {
            font-size: 22px;
            font-weight: bold;
            color: #c0392b;
            letter-spacing: 1px;
        }
        .doc-title {
            font-size: 17px;
            font-weight: bold;
            color: #222;
            margin-top: 4px;
        }
        .doc-sub {
            font-size: 12px;
            color: #666;
        }
        .generated {
            font-size: 11px;
            color: #888;
            margin-top: 4px;
        }

        /* ── Alert banner ─────────────────────────── */
        .claim-banner {
            background: #fdf2f2;
            border-left: 4px solid #c0392b;
            padding: 12px 16px;
            margin-bottom: 24px;
            border-radius: 0 4px 4px 0;
        }
        .claim-banner-label { font-size: 11px; color: #888; text-transform: uppercase; letter-spacing: 1px; }
        .claim-banner-type  { font-size: 16px; font-weight: bold; color: #c0392b; margin-top: 2px; }

        /* ── Sections ─────────────────────────────── */
        .section {
            margin-bottom: 24px;
        }
        .section-title {
            font-size: 13px;
            font-weight: bold;
            text-transform: uppercase;
            letter-spacing: 0.8px;
            color: #c0392b;
            border-bottom: 1px solid #e0e0e0;
            padding-bottom: 5px;
            margin-bottom: 12px;
        }

        /* ── Two-column grid ─────────────────────── */
        .grid-2 { display: table; width: 100%; }
        .col     { display: table-cell; vertical-align: top; width: 50%; padding-right: 24px; }
        .col:last-child { padding-right: 0; }

        .field { margin-bottom: 9px; }
        .field-label {
            font-size: 11px;
            text-transform: uppercase;
            letter-spacing: 0.5px;
            color: #888;
            margin-bottom: 2px;
        }
        .field-value {
            font-size: 13px;
            color: #1a1a1a;
            word-wrap: break-word;
        }
        .field-note { font-size: 11px; color: #555; }
        .field-value.mono {
            font-family: "Courier New", monospace;
            font-size: 12px;
            word-break: break-all;
            background: #f5f5f5;
            padding: 3px 6px;
            border-radius: 3px;
        }

        /* ── Status badges ───────────────────────── */
        .badge {
            display: inline-block;
            padding: 2px 8px;
            border-radius: 10px;
            font-size: 11px;
            font-weight: bold;
            text-transform: uppercase;
        }
        .badge-paid      { background: #d4edda; color: #155724; }
        .badge-pending   { background: #fff3cd; color: #856404; }
        .badge-failed    { background: #f8d7da; color: #721c24; }
        .badge-refunded  { background: #ffe5d0; color: #7d3700; }
        .badge-default   { background: #e2e3e5; color: #383d41; }
        .badge-claimed   { background: #d4edda; color: #155724; }
        .badge-unclaimed { background: #e2e3e5; color: #383d41; }

        /* ── Items table ─────────────────────────── */
        table {
            width: 100%;
            border-collapse: collapse;
            font-size: 12px;
        }
        thead th {
            background: #c0392b;
            color: #fff;
            padding: 8px 10px;
            text-align: left;
            font-size: 11px;
            text-transform: uppercase;
            letter-spacing: 0.5px;
        }
        tbody tr:nth-child(even) { background: #fafafa; }
        tbody tr:nth-child(odd)  { background: #ffffff; }
        tbody td {
            padding: 8px 10px;
            border-bottom: 1px solid #eeeeee;
            vertical-align: top;
        }
        tfoot td {
            padding: 8px 10px;
            font-weight: bold;
            border-top: 2px solid #c0392b;
            background: #fdf2f2;
        }

        /* ── Events / claim log ──────────────────── */
        .event-row {
            border: 1px solid #e0e0e0;
            border-radius: 4px;
            padding: 10px 12px;
            margin-bottom: 8px;
            background: #fafafa;
        }
        .event-header {
            display: table;
            width: 100%;
            margin-bottom: 4px;
        }
        .event-type  { display: table-cell; font-weight: bold; font-size: 12px; color: #1a1a1a; }
        .event-time  { display: table-cell; text-align: right; font-size: 11px; color: #888; }
        .event-payload {
            font-family: "Courier New", monospace;
            font-size: 10px;
            background: #f0f0f0;
            padding: 6px;
            border-radius: 3px;
            word-break: break-all;
            white-space: pre-wrap;
            color: #333;
            margin-top: 4px;
        }

        /* ── Declaration ─────────────────────────── */
        .declaration {
            background: #f9f9f9;
            border: 1px solid #ddd;
            border-radius: 4px;
            padding: 14px 16px;
            font-size: 12px;
            color: #444;
            line-height: 1.7;
        }

        /* ── Notes box ───────────────────────────── */
        .notes-box {
            background: #fffde7;
            border: 1px solid #f9a825;
            border-radius: 4px;
            padding: 10px 14px;
            font-size: 12px;
            color: #5d4037;
            white-space: pre-wrap;
        }

        /* ── Footer ──────────────────────────────── */
        .footer {
            margin-top: 36px;
            border-top: 1px solid #e0e0e0;
            padding-top: 12px;
            font-size: 11px;
            color: #aaa;
            text-align: center;
        }

        /* ── No-data placeholder ─────────────────── */
        .no-data {
            color: #aaa;
            font-style: italic;
            font-size: 12px;
        }
    
        /* ── Timeline, claims, policy ────────────── */
        .utc { color: #888; font-size: 10px; }
        .claim-box { border: 1px solid #d6e9da; background: #f6fbf7; border-radius: 4px; padding: 10px 12px; margin-bottom: 10px; page-break-inside: avoid; }
        .claim-head { font-weight: bold; font-size: 12px; margin-bottom: 4px; }
        .claim-meta { font-size: 11px; color: #555; margin-bottom: 6px; }
        .claim-items { margin: 0 0 0 16px; font-size: 12px; }
        .claim-items li { margin-bottom: 1px; }
        .policy { border-left: 3px solid #999; padding: 4px 0 4px 12px; margin-bottom: 8px; font-size: 12px; color: #333; }
        .policy b { color: #1a1a1a; }
        .muted { color: #777; font-size: 11px; }
        .avoid-break { page-break-inside: avoid; }
</style>
</head>
<body>
@php
    $processor = $evidence['processor'];
    $payment = $evidence['payment'];
    $payer = $evidence['payer'];
    $claims = $evidence['claims'];
    // Local time (app timezone) with UTC beside it, since PayPal works in UTC.
    $when = fn ($t) => $t ? $t->format('M j, Y g:i A T') : 'N/A';
    $utc = fn ($t) => $t ? $t->copy()->utc()->format('M j, Y H:i') . ' UTC' : '';
    $firstClaim = collect($claims)->first(fn ($c) => $c['at']);
    $delay = ($firstClaim && $payment['captured_at'])
        ? $payment['captured_at']->diffForHumans($firstClaim['at'], ['syntax' => \Carbon\CarbonInterface::DIFF_ABSOLUTE, 'parts' => 2])
        : null;
    $wasReversed = !empty($payment['reversals']);
@endphp

    {{-- ── HEADER ──────────────────────────────────────────── --}}
    <div class="header">
        <div class="header-top">
            <div class="header-left">
                <div class="brand">ARAGON RSPS</div>
                <div class="doc-title">{{ $processor }} Dispute Response Document</div>
                <div class="doc-sub">
                    @if ($evidence['isPaypal'])
                        Prepared for submission to the PayPal Resolution Center
                    @else
                        Prepared as evidence for a {{ $processor }} payment dispute
                    @endif
                </div>
            </div>
            <div class="header-right">
                <div style="font-size:13px; font-weight:bold; color:#333;">Order #{{ $order->id }}</div>
                @if ($caseId !== '')
                    <div style="font-size:12px; color:#333;">Case ID: {{ $caseId }}</div>
                @endif
                <div class="generated">Generated: {{ $when($generatedAt) }}</div>
            </div>
        </div>
    </div>

    {{-- ── CLAIM TYPE BANNER ────────────────────────────────── --}}
    <div class="claim-banner">
        <div class="claim-banner-label">Dispute / Claim Type</div>
        <div class="claim-banner-type">{{ $claimTypeLabel }}</div>
        @if ($caseId !== '' || $disputeDate)
            <div class="field-note" style="margin-top:3px;">
                @if ($caseId !== '') {{ $processor }} case {{ $caseId }} @endif
                @if ($caseId !== '' && $disputeDate) · @endif
                @if ($disputeDate) opened {{ $disputeDate->format('F j, Y') }} @endif
            </div>
        @endif
    </div>

    {{-- ── ORDER DETAILS ────────────────────────────────────── --}}
    <div class="section">
        <div class="section-title">Order &amp; Transaction Details</div>
        <div class="grid-2">
            <div class="col">
                <div class="field">
                    <div class="field-label">Order ID</div>
                    <div class="field-value">#{{ $order->id }}</div>
                </div>
                <div class="field">
                    <div class="field-label">Game Account (Username)</div>
                    <div class="field-value">{{ $order->username ?? 'N/A' }}</div>
                </div>
                @if ($order->server_id)
                <div class="field">
                    <div class="field-label">Server ID</div>
                    <div class="field-value">{{ $order->server_id }}</div>
                </div>
                @endif
                <div class="field">
                    <div class="field-label">Payment Method</div>
                    <div class="field-value">{{ $processor }}</div>
                </div>
                <div class="field">
                    <div class="field-label">Order Date</div>
                    <div class="field-value">{{ $when($order->created_at) }}</div>
                    <div class="utc">{{ $utc($order->created_at) }}</div>
                </div>
                @if ($order->checkout_ip)
                <div class="field">
                    <div class="field-label">Checkout IP Address</div>
                    <div class="field-value">{{ $order->checkout_ip }}</div>
                    @if ($order->checkout_user_agent)
                        <div class="field-note" style="word-wrap:break-word;">Browser: {{ $order->checkout_user_agent }}</div>
                    @endif
                </div>
                @endif
            </div>
            <div class="col">
                <div class="field">
                    <div class="field-label">{{ $evidence['isPaypal'] ? 'PayPal Order ID' : $processor . ' Charge / Transaction ID' }}</div>
                    <div class="field-value mono">{{ $order->payment_id ?? 'N/A' }}</div>
                </div>
                @if($order->paypal_capture_id)
                <div class="field">
                    <div class="field-label">PayPal Capture (Transaction) ID</div>
                    <div class="field-value mono">{{ $order->paypal_capture_id }}</div>
                </div>
                @endif
                <div class="field">
                    <div class="field-label">Amount Charged</div>
                    <div class="field-value" style="font-size:15px; font-weight:bold; color:#c0392b;">
                        ${{ number_format($order->amount, 2) }} {{ $order->currency ?? 'USD' }}
                    </div>
                    @if ((float) $order->discount_amount > 0)
                        <div class="field-note">Store sale price: full price ${{ number_format($order->original_amount, 2) }}, ${{ number_format($order->discount_amount, 2) }} off{{ $order->sale ? ' (' . $order->sale->name . ')' : '' }}.</div>
                    @endif
                </div>
                <div class="field">
                    <div class="field-label">Payment</div>
                    @if ($payment['captured_at'])
                        <div class="field-value">{{ $evidence['isPaypal'] ? 'Captured' : 'Confirmed' }} {{ $when($payment['captured_at']) }}</div>
                        <div class="utc">{{ $utc($payment['captured_at']) }}@if ($payment['capture_status']) · status {{ $payment['capture_status'] }}@endif</div>
                    @else
                        <div class="field-value">{{ ucfirst($order->status ?? 'Unknown') }} (no capture recorded)</div>
                    @endif
                    @if ($payment['seller_protection'])
                        <div class="field-note">PayPal Seller Protection: {{ ucwords(strtolower(str_replace('_', ' ', $payment['seller_protection']))) }}@if ($payment['protection_categories']) ({{ implode(', ', array_map(fn ($c) => ucwords(strtolower(str_replace('_', ' ', $c))), $payment['protection_categories'])) }})@endif</div>
                    @endif
                    @foreach ($payment['reversals'] as $r)
                        <div class="field-note">{{ $r['label'] }}: {{ $when($r['at']) }}</div>
                    @endforeach
                </div>
            </div>
        </div>
    </div>

    {{-- ── PAYER ────────────────────────────────────────────── --}}
    @if ($payer)
    <div class="section avoid-break">
        <div class="section-title">Payer (as reported by PayPal)</div>
        <div class="grid-2">
            <div class="col">
                <div class="field">
                    <div class="field-label">Payer Name</div>
                    <div class="field-value">{{ $payer['name'] ?? 'N/A' }}</div>
                </div>
                <div class="field">
                    <div class="field-label">Payer Email</div>
                    <div class="field-value">{{ $payer['email'] ?? 'N/A' }}</div>
                </div>
            </div>
            <div class="col">
                <div class="field">
                    <div class="field-label">PayPal Payer ID</div>
                    <div class="field-value mono">{{ $payer['payer_id'] ?? 'N/A' }}</div>
                </div>
                <div class="field">
                    <div class="field-label">Payer Country</div>
                    <div class="field-value">{{ $payer['country'] ?? 'N/A' }}</div>
                </div>
            </div>
        </div>
        <p class="muted">The buyer logged in to this PayPal account and approved the payment on PayPal's own checkout page; the store never sees PayPal login details.</p>
    </div>
    @endif

    {{-- ── TIMELINE ─────────────────────────────────────────── --}}
    <div class="section avoid-break">
        <div class="section-title">Timeline</div>
        <table>
            <thead>
                <tr><th style="width:32%;">Time</th><th>Event</th></tr>
            </thead>
            <tbody>
                @foreach ($evidence['timeline'] as $row)
                    <tr>
                        <td>{{ $when($row['at']) }}<br><span class="utc">{{ $utc($row['at']) }}</span></td>
                        <td>{{ $row['label'] }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
        @if ($delay)
            <p class="muted" style="margin-top:6px;">The items were delivered in game {{ $delay }} after the payment was captured.</p>
        @endif
    </div>

    {{-- ── ORDER ITEMS ──────────────────────────────────────── --}}
    <div class="section">
        <div class="section-title">Purchased Items</div>
        @if($order->orderItems->count() > 0)
            <table>
                <thead>
                    <tr>
                        <th>#</th>
                        <th>Store Product</th>
                        <th>Unit Price</th>
                        <th>Qty</th>
                        <th>Delivered</th>
                        <th>Delivered At</th>
                        <th>Claim IP</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach($order->orderItems as $i => $item)
                        <tr>
                            <td>{{ $i + 1 }}</td>
                            <td><strong>{{ $item->product_name ?? 'Unknown Item' }}</strong></td>
                            <td>${{ number_format($item->price, 2) }}@if ($item->original_price !== null && (float) $item->original_price > (float) $item->price) <span style="color:#777; text-decoration:line-through;">${{ number_format($item->original_price, 2) }}</span>@endif</td>
                            <td>{{ $item->qty_units }}</td>
                            <td>
                                <span class="badge {{ $item->claimed ? 'badge-claimed' : 'badge-unclaimed' }}">
                                    {{ $item->claimed ? 'Yes' : 'Not yet' }}
                                </span>
                            </td>
                            <td>
                                @if($item->claimed && $item->claimed_at)
                                    {{ $item->claimed_at->format('M j, Y g:i A') }}
                                @elseif($item->claimed)
                                    <span class="no-data">Date not recorded</span>
                                @else
                                    <span class="no-data">-</span>
                                @endif
                            </td>
                            <td>{{ $item->claim_ip ?: '-' }}</td>
                        </tr>
                    @endforeach
                </tbody>
                <tfoot>
                    <tr>
                        <td colspan="4">Order Total</td>
                        <td colspan="3">${{ number_format($order->amount, 2) }} {{ $order->currency ?? 'USD' }}</td>
                    </tr>
                </tfoot>
            </table>
        @else
            <p class="no-data">No line items recorded for this order.</p>
        @endif
    </div>

    {{-- ── PROOF OF DELIVERY ────────────────────────────────── --}}
    <div class="section">
        <div class="section-title">Proof of Delivery (In-Game Claims)</div>
        <p class="muted" style="margin-bottom:8px;">
            Purchases are not delivered automatically: the player logs in to the game account "{{ $order->username }}" and types
            the command ::claimdonation, and the game server then collects the items from this store and puts them in that account.
        </p>
        @forelse ($claims as $claim)
            <div class="claim-box">
                <div class="claim-head">
                    Claimed {{ $claim['at'] ? $when($claim['at']) : '(time not recorded)' }}
                    @if ($claim['at']) <span class="utc">{{ $utc($claim['at']) }}</span> @endif
                </div>
                <div class="claim-meta">
                    Game account: <b>{{ $claim['account'] }}</b>
                    @if ($claim['ip']) · IP address: <b>{{ $claim['ip'] }}</b> @endif
                    @if ($claim['event']) · claim record #{{ $claim['event']->id }}@if ($claim['event_on_other_order']) (logged on order #{{ $claim['event_on_other_order'] }}, delivered in the same claim)@endif @endif
                </div>
                @if ($claim['delivered'])
                    <div class="claim-meta" style="margin-bottom:2px;">Game items handed to the account{{ $claim['from_listing'] ? ' (from the product contents as listed in the store)' : '' }}:</div>
                    <ul class="claim-items">
                        @foreach ($claim['delivered'] as $d)
                            <li>{{ number_format($d['qty']) }} x {{ $d['name'] ?? 'Game item' }} <span class="muted">(item id {{ $d['item_id'] }})</span></li>
                        @endforeach
                    </ul>
                @endif
                @if ($claim['other_orders'])
                    <div class="muted" style="margin-top:4px;">The same claim also delivered order(s) #{{ implode(', #', $claim['other_orders']) }} of this account.</div>
                @endif
            </div>
        @empty
            <p class="no-data">The items of this order have not been claimed in game yet.</p>
        @endforelse
    </div>

    {{-- ── EVIDENCE FOR THIS CLAIM TYPE ─────────────────────── --}}
    @php
        $history = $evidence['history'];
        $nearby = $evidence['nearby'];
        $hasIps = $order->checkout_ip || collect($claims)->pluck('ip')->filter()->isNotEmpty();
        $histCols = fn ($h) => $h['reversed'] ? 'Reversed / refunded' : ($h['claimed'] ? 'Yes' : 'Not yet');
    @endphp
    @if (in_array($claimTypeKey, ['unauthorized', 'general']) && $history)
        <div class="section">
            <div class="section-title">Purchase History of Game Account "{{ $order->username }}"</div>
            <table>
                <thead>
                    <tr><th>Order</th><th>Date</th><th>Amount</th><th>Items</th><th>Delivered</th>@if ($payer)<th>Same PayPal payer</th>@endif<th>Same IP address</th></tr>
                </thead>
                <tbody>
                    @foreach ($history as $h)
                        <tr>
                            <td>#{{ $h['id'] }}</td>
                            <td>{{ $h['at']->format('M j, Y') }}</td>
                            <td>${{ number_format($h['amount'], 2) }}</td>
                            <td>{{ $h['items'] }}</td>
                            <td>{{ $histCols($h) }}</td>
                            @if ($payer)<td>{{ $h['same_payer'] ? 'Yes' : 'No' }}</td>@endif
                            <td>{{ $hasIps ? ($h['same_ip'] ? 'Yes' : 'No') : '-' }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
            <p class="muted" style="margin-top:6px;">Other paid orders of this game account in our records (at most 50, oldest first). "Same IP address": that order was placed or claimed from an IP address this order was placed or claimed from.@if (!$hasIps) No IP address is recorded for this order, so the column is left empty.@endif</p>
        </div>
    @endif

    @if ($claimTypeKey === 'duplicate')
        <div class="section avoid-break">
            <div class="section-title">Other Orders Within 7 Days</div>
            @if ($nearby)
                <table>
                    <thead>
                        <tr><th>Order</th><th>Date</th><th>Amount</th><th>Transaction ID</th><th>Items</th><th>Delivered</th></tr>
                    </thead>
                    <tbody>
                        <tr style="background:#fdf2f2;">
                            <td><b>#{{ $order->id }}</b> (this order)</td>
                            <td>{{ $when($order->created_at) }}</td>
                            <td>${{ number_format($order->amount, 2) }}</td>
                            <td style="font-family:'Courier New', monospace; font-size:10px;">{{ $order->paypal_capture_id ?: $order->payment_id }}</td>
                            <td>{{ $order->orderItems->map(fn ($i) => $i->qty_units . ' x ' . $i->product_name)->implode(', ') }}</td>
                            <td>{{ $claims ? 'Yes' : 'Not yet' }}</td>
                        </tr>
                        @foreach ($nearby as $h)
                            <tr>
                                <td>#{{ $h['id'] }}</td>
                                <td>{{ $when($h['at']) }}</td>
                                <td>${{ number_format($h['amount'], 2) }}</td>
                                <td style="font-family:'Courier New', monospace; font-size:10px;">{{ $h['transaction'] }}</td>
                                <td>{{ $h['items'] }}</td>
                                <td>{{ $histCols($h) }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            @else
                <p style="font-size:12px;">Game account "{{ $order->username }}" placed no other paid order within 7 days before or after this one.</p>
            @endif
        </div>
    @endif

    @if ($claimTypeKey === 'significantly_not_as_described')
        <div class="section avoid-break">
            <div class="section-title">What Each Product Contains</div>
            <p class="muted" style="margin-bottom:6px;">Each store product is a fixed set of game items. Contents per unit bought, as the product is set up in the store:</p>
            <table>
                <thead>
                    <tr><th>Store Product</th><th>Qty Bought</th><th>Game Items per Unit</th></tr>
                </thead>
                <tbody>
                    @foreach ($evidence['contents'] as $c)
                        <tr>
                            <td><b>{{ $c['name'] }}</b></td>
                            <td>{{ $c['qty_units'] }}</td>
                            <td>
                                @forelse ($c['per_unit'] as $l)
                                    {{ number_format($l['qty']) }} x {{ $l['name'] ?? 'Game item' }} <span class="muted">(item id {{ $l['item_id'] }})</span><br>
                                @empty
                                    <span class="no-data">Product no longer in the store</span>
                                @endforelse
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @endif

    {{-- ── STORE POLICY ─────────────────────────────────────── --}}
    {{-- Quoted word for word from store/terms.blade.php (sections 3.1, 3.3, 4.1); keep in sync. --}}
    <div class="section avoid-break">
        <div class="section-title">Store Terms Accepted at Checkout</div>
        <p style="font-size:12px; margin-bottom:8px;">
            @if ($order->terms_accepted_at)
                Before this order was created, the buyer ticked the box
                "I agree to the Terms &amp; Conditions and understand all sales are final with no refunds."
                Our server recorded the acceptance on <b>{{ $when($order->terms_accepted_at) }}</b> ({{ $utc($order->terms_accepted_at) }})@if ($order->checkout_ip) from IP address <b>{{ $order->checkout_ip }}</b>@endif;
                terms version {{ $order->terms_version }}. The store refuses a checkout without it.
            @else
                The store's checkout cannot be started until the buyer ticks the box
                "I agree to the Terms &amp; Conditions and understand all sales are final with no refunds."
            @endif
            The terms are published at {{ route('store.terms') }}. Relevant sections:
        </p>
        <div class="policy"><b>3.1 Virtual Items.</b> All items, currency, and services available for purchase in our store are virtual goods that exist solely within the Aragon RSPS game environment. These items have no real-world monetary value and cannot be exchanged for cash or real-world goods.</div>
        <div class="policy"><b>3.3 Delivery.</b> Virtual items are typically delivered to your in-game account within 24 hours of payment confirmation. In rare cases, delivery may take up to 48 hours. If you do not receive your items within this timeframe, please contact our support team.</div>
        <div class="policy"><b>4.1 No Refunds.</b> Due to the digital nature of our products and services, all purchases are final and non-refundable.</div>
    </div>

    {{-- ── ADDITIONAL NOTES ─────────────────────────────────── --}}
    @if($notes !== '')
    <div class="section">
        <div class="section-title">Additional Notes</div>
        <div class="notes-box">{{ $notes }}</div>
    </div>
    @endif

    {{-- ── MERCHANT DECLARATION ────────────────────────────── --}}
    {{-- Every sentence states only what the records above show: wording changes with what was delivered. --}}
    @php
        $total = $order->orderItems->count();
        $claimedCount = $order->orderItems->where('claimed', true)->count();
        $money = '$' . number_format($order->amount, 2) . ' ' . ($order->currency ?? 'USD');
        $account = e($order->username);
        $ips = collect($claims)->pluck('ip')->filter()->unique()->implode(', ');
        $paidAt = $payment['captured_at'];
        $captured = $evidence['isPaypal'] ? 'captured' : 'confirmed';
        $payerLine = $payer
            ? 'by the holder of the PayPal account ' . e($payer['email'] ?? $payer['payer_id'] ?? '') . ($payer['payer_id'] ? ' (payer ID ' . e($payer['payer_id']) . ')' : '')
            : 'by the buyer on ' . e($processor) . "'s own payment page";
        $deliveredSentence = $firstClaim
            ? 'The items were delivered in game to the account "' . $account . '" on ' . $when($firstClaim['at'])
                . ($ips !== '' ? ' (IP address ' . e($ips) . ')' : '') . ($delay ? ', ' . $delay . ' after the payment was captured' : '') . '.'
            : null;
        $pendingSentence = $total > 0 && $claimedCount < $total
            ? ($claimedCount === 0
                ? 'As of ' . $when($generatedAt) . ' the items have not been collected yet. They are held for the account "' . $account . '" and are handed over in full whenever the player logs in and types ::claimdonation; nothing has been withheld.'
                : $claimedCount . ' of ' . $total . ' products have been collected so far; the rest are held for the account "' . $account . '" and are handed over in full whenever the player types ::claimdonation.')
            : null;
        $howDelivery = 'Delivery happens only when someone logged in to the game account "' . $account . '", with its password, types the command ::claimdonation in game.';
        $others = collect($history);
        $cleanOthers = $others->reject(fn ($h) => $h['reversed']);
        $samePayer = $others->where('same_payer', true)->count();
        $claimIps = collect($claims)->pluck('ip')->filter()->unique();
        $checkoutSentence = $order->checkout_ip
            ? 'The order was placed from IP address ' . e($order->checkout_ip)
                . ($claimIps->contains($order->checkout_ip) ? ', the same address the items were later claimed in game from' : '') . '.'
            : null;
        $termsSentence = $order->terms_accepted_at
            ? 'Before paying, the buyer ticked the box agreeing to the store terms, which state that the items are virtual goods and that all sales are final (sections 3.1 and 4.1); our server recorded this on ' . $when($order->terms_accepted_at) . '.'
            : 'Our checkout cannot be started until the buyer ticks agreement to the store terms, which state that the items are virtual goods and that all sales are final (sections 3.1 and 4.1).';
        $sameIp = $others->where('same_ip', true)->count();
    @endphp
    <div class="section avoid-break">
        <div class="section-title">Merchant Declaration</div>
        <div class="declaration">
            <p>
                We are responding to a {{ $processor }} dispute of type <strong>{{ $claimTypeLabel }}</strong>
                about order #{{ $order->id }} ({{ $money }}), made in our online store for the game Aragon RSPS.
                The order bought virtual game items, which are delivered inside the game rather than shipped.
            </p>
            <br>

            @if ($claimTypeKey === 'item_not_received')
                <p>
                    @if ($deliveredSentence)
                        {!! $deliveredSentence !!} {!! $howDelivery !!}
                        The game items handed over are listed under Proof of Delivery.
                    @endif
                    @if ($pendingSentence) {!! $pendingSentence !!} @endif
                    @if (!$deliveredSentence && !$pendingSentence)
                        No items are recorded for this order.
                    @endif
                </p>

            @elseif ($claimTypeKey === 'unauthorized')
                <p>
                    @if ($payer)
                        The payment was approved {!! $payerLine !!}{{ $payer['country'] ? ', country ' . $payer['country'] : '' }},
                        on PayPal's own checkout page; our store never sees or handles PayPal logins.
                    @else
                        The payment was approved {!! $payerLine !!}; our store never handles the buyer's wallet or payment details.
                    @endif
                    @if ($paidAt) It was {{ $captured }} on {{ $when($paidAt) }}. @endif
                    The buyer named the game account "{{ $order->username }}" to receive the items.
                    @if ($checkoutSentence) {!! $checkoutSentence !!} @endif
                </p>
                @if ($deliveredSentence)
                    <br>
                    <p>{!! $deliveredSentence !!} {!! $howDelivery !!}</p>
                @elseif ($pendingSentence)
                    <br>
                    <p>{!! $pendingSentence !!}</p>
                @endif
                @if ($others->isNotEmpty())
                    <br>
                    <p>
                        The game account "{{ $order->username }}" has {{ $others->count() }} other paid {{ \Illuminate\Support\Str::plural('order', $others->count()) }} in our records
                        (see Purchase History){{ implode('', array_map(fn ($x) => ', ' . $x, array_filter([
                            $payer && $samePayer ? $samePayer . ' of them paid from the same PayPal account' : null,
                            $sameIp ? $sameIp . ' placed or claimed from the same IP address' : null,
                        ]))) }}.
                        @if ($cleanOthers->count() === $others->count())
                            None of those payments was disputed or reversed.
                        @endif
                    </p>
                @endif

            @elseif ($claimTypeKey === 'significantly_not_as_described')
                <p>
                    Each product in our store is a fixed set of game items, and the order bought:
                    {{ $order->orderItems->map(fn ($i) => $i->qty_units . ' x ' . $i->product_name)->implode(', ') }}.
                    The contents of each product are listed under What Each Product Contains.
                    @if ($firstClaim)
                        The game items handed to the account, listed under Proof of Delivery, are those contents.
                    @endif
                </p>
                <br>
                <p>
                    @if ($deliveredSentence) {!! $deliveredSentence !!} @endif
                    @if ($pendingSentence) {!! $pendingSentence !!} @endif
                    The items are virtual goods that exist only inside the game and have no value outside it, as the store terms
                    (section 3.1) state.
                </p>

            @elseif ($claimTypeKey === 'duplicate')
                <p>
                    Order #{{ $order->id }} is a single payment with {{ $order->paypal_capture_id ? 'PayPal capture ID' : 'transaction ID' }}
                    <strong>{{ $order->paypal_capture_id ?: $order->payment_id }}</strong>{{ $paidAt ? ', ' . $captured . ' once on ' . $when($paidAt) : '' }}.
                    @if (empty($evidence['sameTransaction']))
                        No other order in our records carries this transaction.
                    @endif
                </p>
                <br>
                <p>
                    @if ($nearby)
                        The game account "{{ $order->username }}" placed {{ count($nearby) }} other paid {{ \Illuminate\Support\Str::plural('order', count($nearby)) }}
                        within 7 days of this one (see Other Orders Within 7 Days). Each was a separate checkout the buyer approved,
                        with its own transaction ID and its own items.
                    @else
                        The game account "{{ $order->username }}" placed no other paid order within 7 days of this one, so the buyer was charged once.
                    @endif
                </p>

            @elseif ($claimTypeKey === 'subscription_cancelled')
                <p>
                    Our store sells one-time purchases only. It has no subscriptions or recurring billing and keeps no
                    billing agreement that would let it charge the buyer again. Order #{{ $order->id }} was a single payment of
                    {{ $money }} approved {!! $payerLine !!}{{ $paidAt ? ' and ' . $captured . ' on ' . $when($paidAt) : '' }}.
                    No further charges were made from it, and none can be.
                </p>
                @if ($deliveredSentence)
                    <br>
                    <p>{!! $deliveredSentence !!}</p>
                @endif

            @else
                <p>
                    We contest this dispute. The payment was approved {!! $payerLine !!}{{ $paidAt ? ' and ' . $captured . ' on ' . $when($paidAt) : '' }}.
                    @if ($deliveredSentence) {!! $deliveredSentence !!} {!! $howDelivery !!} @endif
                    @if ($pendingSentence) {!! $pendingSentence !!} @endif
                    {!! $termsSentence !!}
                </p>
            @endif

            <br>
            <p>
                The records above come from our order system and from the payment events {{ $processor }} sent us.
                We ask {{ $processor }} to review them and resolve this dispute in the merchant's favour, and we are happy to
                provide anything else that would help.
            </p>
        </div>
    </div>

    {{-- ── FOOTER ───────────────────────────────────────────── --}}
    <div class="footer">
        Aragon RSPS &nbsp;·&nbsp; Dispute Response Document &nbsp;·&nbsp;
        Order #{{ $order->id }}@if ($caseId !== '') &nbsp;·&nbsp; Case {{ $caseId }}@endif &nbsp;·&nbsp; {{ $generatedAt->copy()->utc()->format('Y-m-d H:i:s') }} UTC
        <br>
        This document was generated from our order records and is intended solely for use in {{ $processor }} dispute resolution.
    </div>

</body>
</html>
