<!DOCTYPE html>
<html>
<head>
    <meta charset="UTF-8">
    <title>PayPal Dispute Response – Order #{{ $order->id }}</title>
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
            word-break: break-all;
        }
        .field-value.mono {
            font-family: "Courier New", monospace;
            font-size: 12px;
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
    </style>
</head>
<body>

    {{-- ── HEADER ──────────────────────────────────────────── --}}
    <div class="header">
        <div class="header-top">
            <div class="header-left">
                <div class="brand">ARAGON RSPS</div>
                <div class="doc-title">PayPal Dispute Response Document</div>
                <div class="doc-sub">Prepared for submission to PayPal Resolution Centre</div>
            </div>
            <div class="header-right">
                <div style="font-size:13px; font-weight:bold; color:#333;">Order #{{ $order->id }}</div>
                <div class="generated">Generated: {{ $generatedAt->format('F j, Y \a\t g:i A T') }}</div>
            </div>
        </div>
    </div>

    {{-- ── CLAIM TYPE BANNER ────────────────────────────────── --}}
    <div class="claim-banner">
        <div class="claim-banner-label">Dispute / Claim Type</div>
        <div class="claim-banner-type">{{ $claimTypeLabel }}</div>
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
                    <div class="field-label">Player / Username</div>
                    <div class="field-value">{{ $order->username ?? 'N/A' }}</div>
                </div>
                <div class="field">
                    <div class="field-label">Server ID</div>
                    <div class="field-value">{{ $order->server_id ?? 'N/A' }}</div>
                </div>
                <div class="field">
                    <div class="field-label">Payment Method</div>
                    <div class="field-value">{{ ucfirst($order->payment_method ?? 'N/A') }}</div>
                </div>
                <div class="field">
                    <div class="field-label">Order Status</div>
                    <div class="field-value">
                        @php
                            $badgeClass = match($order->status ?? '') {
                                'paid'     => 'badge-paid',
                                'pending'  => 'badge-pending',
                                'failed'   => 'badge-failed',
                                'refunded' => 'badge-refunded',
                                default    => 'badge-default',
                            };
                        @endphp
                        <span class="badge {{ $badgeClass }}">{{ ucfirst($order->status ?? 'Unknown') }}</span>
                    </div>
                </div>
            </div>
            <div class="col">
                <div class="field">
                    <div class="field-label">PayPal Transaction / Order ID</div>
                    <div class="field-value mono">{{ $order->payment_id ?? 'N/A' }}</div>
                </div>
                @if($order->paypal_capture_id)
                <div class="field">
                    <div class="field-label">PayPal Capture ID</div>
                    <div class="field-value mono">{{ $order->paypal_capture_id }}</div>
                </div>
                @endif
                <div class="field">
                    <div class="field-label">Amount Charged</div>
                    <div class="field-value" style="font-size:15px; font-weight:bold; color:#c0392b;">
                        ${{ number_format($order->amount, 2) }} {{ $order->currency ?? 'USD' }}
                    </div>
                    @if ((float) $order->discount_amount > 0)
                        <div style="font-size:11px; color:#555;">Store sale price: full price ${{ number_format($order->original_amount, 2) }}, ${{ number_format($order->discount_amount, 2) }} off{{ $order->sale ? ' (' . $order->sale->name . ')' : '' }}.</div>
                    @endif
                </div>
                <div class="field">
                    <div class="field-label">Order Date</div>
                    <div class="field-value">{{ $order->created_at->format('F j, Y \a\t g:i A T') }}</div>
                </div>
                @php $claimState = $order->claim_state; @endphp
                <div class="field">
                    <div class="field-label">Fulfilment State</div>
                    <div class="field-value">
                        <span class="badge {{ in_array($claimState, ['fully_claimed']) ? 'badge-claimed' : 'badge-unclaimed' }}">
                            {{ ucwords(str_replace('_', ' ', $claimState)) }}
                        </span>
                    </div>
                </div>
            </div>
        </div>
    </div>

    {{-- ── ORDER ITEMS ──────────────────────────────────────── --}}
    <div class="section">
        <div class="section-title">Purchased Items &amp; Fulfilment Proof</div>
        @if($order->orderItems->count() > 0)
            <table>
                <thead>
                    <tr>
                        <th>#</th>
                        <th>Item / Product</th>
                        <th>Unit Price</th>
                        <th>Qty</th>
                        <th>Total Units</th>
                        <th>Claimed In-Game</th>
                        <th>Claimed At</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach($order->orderItems as $i => $item)
                        <tr>
                            <td>{{ $i + 1 }}</td>
                            <td><strong>{{ $item->product_name ?? 'Unknown Item' }}</strong></td>
                            <td>${{ number_format($item->price, 2) }}@if ($item->original_price !== null && (float) $item->original_price > (float) $item->price) <span style="color:#777; text-decoration:line-through;">${{ number_format($item->original_price, 2) }}</span>@endif</td>
                            <td>{{ $item->qty_units }}</td>
                            <td>{{ $item->total_qty }}</td>
                            <td>
                                <span class="badge {{ $item->claimed ? 'badge-claimed' : 'badge-unclaimed' }}">
                                    {{ $item->claimed ? 'Yes – Claimed' : 'No' }}
                                </span>
                            </td>
                            <td>
                                @if($item->claimed && $item->claimed_at)
                                    {{ $item->claimed_at->format('M j, Y g:i A') }}
                                @elseif($item->claimed)
                                    <span class="no-data">Claimed (date N/A)</span>
                                @else
                                    <span class="no-data">—</span>
                                @endif
                            </td>
                        </tr>
                    @endforeach
                </tbody>
                <tfoot>
                    <tr>
                        <td colspan="2">Order Total</td>
                        <td colspan="3">&nbsp;</td>
                        <td colspan="2">${{ number_format($order->amount, 2) }} {{ $order->currency ?? 'USD' }}</td>
                    </tr>
                </tfoot>
            </table>
        @else
            <p class="no-data">No line items recorded for this order.</p>
        @endif
    </div>

    {{-- ── CLAIM / FULFILMENT EVENTS ────────────────────────── --}}
    <div class="section">
        <div class="section-title">In-Game Claim Events (Fulfilment Log)</div>
        @if($claimEvents->count() > 0)
            @foreach($claimEvents as $event)
                <div class="event-row">
                    <div class="event-header">
                        <div class="event-type">
                            {{ str_replace(['_', ':'], [' ', ' → '], $event->event_type ?? 'Unknown Event') }}
                        </div>
                        <div class="event-time">{{ $event->created_at->format('M j, Y g:i A T') }}</div>
                    </div>
                    @if(!empty($event->payload))
                        <div class="event-payload">{{ json_encode($event->payload, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) }}</div>
                    @endif
                </div>
            @endforeach
        @else
            <p class="no-data">No in-game claim events recorded for this order.</p>
        @endif
    </div>

    {{-- ── ADDITIONAL NOTES ─────────────────────────────────── --}}
    @if(!empty($notes))
    <div class="section">
        <div class="section-title">Additional Notes</div>
        <div class="notes-box">{{ $notes }}</div>
    </div>
    @endif

    {{-- ── MERCHANT DECLARATION ────────────────────────────── --}}
    <div class="section">
        <div class="section-title">Merchant Declaration</div>
        <div class="declaration">
            <p>
                This document has been automatically generated from our order management system for the purpose
                of responding to a PayPal dispute of type: <strong>{{ $claimTypeLabel }}</strong>.
            </p>
            <br>
            @if($claimTypeKey === 'item_not_received')
            <p>
                Our records confirm that the digital goods associated with Order #{{ $order->id }} were
                delivered to the player account <strong>{{ $order->username }}</strong> in-game.
                The fulfilment log above captures the exact timestamp(s) at which each item was claimed
                by the player, providing evidence that the goods were received.
            </p>
            @elseif($claimTypeKey === 'unauthorized')
            <p>
                Our records show this order was placed using the PayPal account associated with the
                transaction ID <strong>{{ $order->payment_id }}</strong>. The checkout was successfully
                completed with a confirmed payment (Capture ID:
                <strong>{{ $order->paypal_capture_id ?? 'N/A' }}</strong>), after which the purchased
                digital goods were manually claimed in-game by player
                <strong>{{ $order->username }}</strong>. The corresponding fulfilment records, timestamps,
                and claim information are included in this document for PayPal's review.
            </p>
            @elseif($claimTypeKey === 'significantly_not_as_described')
            <p>
                The items purchased are digital in-game currency / items for an online game server.
                The line items listed above match exactly what was advertised and sold in our store.
                Delivery was confirmed in-game as evidenced by the fulfilment log above.
            </p>
            @elseif($claimTypeKey === 'duplicate')
            <p>
                Our system assigns a unique Order ID and PayPal Capture ID to every transaction.
                Order #{{ $order->id }} carries a unique Capture ID of <strong>{{ $order->paypal_capture_id ?? $order->payment_id }}</strong>.
                This is a single, non-duplicate transaction.
            </p>
            @else
            <p>
                We respectfully contest this dispute. Our records demonstrate that the transaction was
                legitimate, the goods were delivered in-game, and the player account associated with
                this order received and acknowledged the purchased items.
            </p>
            @endif
            <br>
            <p>
                We request that PayPal review the evidence provided herein and resolve this dispute in
                the merchant's favour. We are happy to provide any additional information upon request.
            </p>
        </div>
    </div>

    {{-- ── FOOTER ───────────────────────────────────────────── --}}
    <div class="footer">
        Aragon RSPS &nbsp;·&nbsp; Dispute Response Document &nbsp;·&nbsp;
        Order #{{ $order->id }} &nbsp;·&nbsp; {{ $generatedAt->format('Y-m-d H:i:s T') }}
        <br>
        This document was generated automatically and is intended solely for use in PayPal dispute resolution.
    </div>

</body>
</html>
