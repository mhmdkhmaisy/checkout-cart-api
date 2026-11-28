<?php

namespace App\Services\Orders;

use App\Models\Order;
use App\Models\OrderEvent;
use App\Services\Wiki\WikiData;
use Carbon\Carbon;
use Illuminate\Support\Collection;

/**
 * Gathers what the dispute response PDF shows for one order: who paid (from PayPal's events), when the payment
 * was captured, every in-game claim (from the order items, so orders delivered together with others are covered
 * too), the exact game items handed out, and a timeline. Read only.
 */
class DisputeEvidence
{
    /** A claim event and the order items it belongs to are matched when their times are this close. */
    private const CLAIM_MATCH_SECONDS = 5;

    /** Orders this close to the disputed one are listed for a "duplicate" claim. */
    private const NEARBY_DAYS = 7;

    public function __construct(private WikiData $wiki)
    {
    }

    public function build(Order $order): array
    {
        $order->loadMissing(['orderItems.product.bundleItems', 'events', 'sale']);
        $events = $order->events->sortBy('created_at')->values();

        $payer = $this->payer($events);
        $payment = $this->payment($order, $events);
        $claims = $this->claims($order);
        $this->attachDeliveredItems($order, $claims);
        $history = $this->history($order, $payer, $claims);

        return [
            'processor' => $this->processorLabel($order),
            'isPaypal' => strtolower((string) $order->payment_method) === 'paypal',
            'payer' => $payer,
            'payment' => $payment,
            'claims' => $claims,
            'timeline' => $this->timeline($order, $events, $payment, $claims),
            'contents' => $this->contents($order),
            'history' => $history,
            'nearby' => array_values(array_filter($history, fn ($h) => abs($h['at']->diffInDays($order->created_at, false)) <= self::NEARBY_DAYS)),
            'sameTransaction' => $this->sameTransaction($order),
        ];
    }

    /**
     * The account's other orders (newest last, at most 50), each with its PayPal payer ID, claim IPs and whether
     * the payment was later reversed or refunded. Used for "unauthorized" (a paying history) and "duplicate"
     * (separate checkouts).
     */
    private function history(Order $order, ?array $payer, array $claims): array
    {
        if (!$order->username) {
            return [];
        }

        $others = Order::where('username', $order->username)
            ->where('id', '!=', $order->id)
            ->whereIn('status', ['paid', 'refunded'])
            ->with(['orderItems', 'events' => fn ($q) => $q->whereIn('event_type', ['CHECKOUT.ORDER.APPROVED', 'PAYMENT.CAPTURE.REVERSED', 'PAYMENT.CAPTURE.REFUNDED'])])
            ->orderBy('created_at')
            ->limit(50)
            ->get();

        // IP addresses this order was placed or claimed from, compared with the other orders' ones.
        $myIps = collect($claims)->pluck('ip')->push($order->checkout_ip)->filter()->unique()->all();

        return $others->map(function (Order $o) use ($payer, $myIps) {
            $payerId = null;
            foreach ($o->events as $e) {
                $payerId ??= $e->payload['resource']['payer']['payer_id'] ?? null;
            }
            $ips = $o->orderItems->pluck('claim_ip')->push($o->checkout_ip)->filter()->unique()->values()->all();
            $reversed = $o->status === 'refunded' || $o->events->contains(fn ($e) => in_array($e->event_type, ['PAYMENT.CAPTURE.REVERSED', 'PAYMENT.CAPTURE.REFUNDED'], true));

            return [
                'id' => $o->id,
                'at' => $o->created_at,
                'amount' => (float) $o->amount,
                'currency' => $o->currency ?? 'USD',
                'method' => $this->processorLabel($o),
                'transaction' => $o->paypal_capture_id ?: $o->payment_id,
                'items' => $o->orderItems->map(fn ($i) => $i->qty_units . ' x ' . $i->product_name)->implode(', '),
                'claimed' => $o->orderItems->isNotEmpty() && $o->orderItems->every(fn ($i) => $i->claimed),
                'same_payer' => $payer && $payer['payer_id'] && $payerId === $payer['payer_id'],
                'same_ip' => (bool) array_intersect($ips, $myIps),
                'reversed' => $reversed,
            ];
        })->all();
    }

    /** What each store product in the order contains (as the product is set up now), with game item names. */
    private function contents(Order $order): array
    {
        $rows = [];
        $ids = [];
        foreach ($order->orderItems as $item) {
            $lines = [];
            $product = $item->product;
            if ($product && $product->bundleItems->isNotEmpty()) {
                foreach ($product->bundleItems as $b) {
                    $lines[] = ['item_id' => (int) $b->item_id, 'qty' => (int) $b->qty_unit];
                }
            } elseif ($product && $product->item_id) {
                $lines[] = ['item_id' => (int) $product->item_id, 'qty' => (int) ($product->qty_unit ?: 1)];
            }
            foreach ($lines as $l) {
                $ids[] = $l['item_id'];
            }
            $rows[] = ['name' => $item->product_name, 'qty_units' => (int) $item->qty_units, 'per_unit' => $lines];
        }

        $names = $this->itemNames(array_unique($ids));
        foreach ($rows as &$row) {
            foreach ($row['per_unit'] as &$l) {
                $l['name'] = $names[$l['item_id']] ?? null;
            }
        }

        return $rows;
    }

    /** Other orders in our records that carry this order's PayPal order or capture ID (should be none). */
    private function sameTransaction(Order $order): array
    {
        $ids = array_filter([$order->payment_id, $order->paypal_capture_id]);
        if (!$ids) {
            return [];
        }

        return Order::where('id', '!=', $order->id)
            ->where(fn ($q) => $q->whereIn('payment_id', $ids)->orWhereIn('paypal_capture_id', $ids))
            ->pluck('id')
            ->all();
    }

    private function processorLabel(Order $order): string
    {
        return match (strtolower((string) $order->payment_method)) {
            'paypal' => 'PayPal',
            'coinbase' => 'Coinbase Commerce',
            default => ucfirst((string) ($order->payment_method ?: 'Unknown')),
        };
    }

    /** Payer details PayPal sent with the order approval (or the capture response). */
    private function payer(Collection $events): ?array
    {
        foreach ($events as $event) {
            $p = $event->payload ?? [];
            $payer = $p['resource']['payer'] ?? $p['capture']['response']['payer'] ?? null;
            if (is_array($payer)) {
                $name = trim(($payer['name']['given_name'] ?? '') . ' ' . ($payer['name']['surname'] ?? ''));

                return [
                    'name' => $name !== '' ? $name : null,
                    'email' => $payer['email_address'] ?? null,
                    'payer_id' => $payer['payer_id'] ?? null,
                    'country' => $payer['address']['country_code'] ?? null,
                ];
            }
        }

        return null;
    }

    /** When and how the payment was captured, plus any later reversal or refund. */
    private function payment(Order $order, Collection $events): array
    {
        $captured = null;
        $status = null;
        $protection = null;
        $categories = [];

        foreach ($events as $event) {
            $p = $event->payload ?? [];
            $type = $event->event_type;
            $capture = null;
            if ($type === 'PAYMENT.CAPTURE.COMPLETED') {
                $capture = ($p['resource_type'] ?? null) === 'capture' || isset($p['resource']['seller_protection'])
                    ? $p['resource']
                    : ($p['capture']['response']['purchase_units'][0]['payments']['captures'][0] ?? null);
            }
            if (is_array($capture)) {
                $captured ??= $this->time($capture['create_time'] ?? null) ?? $event->created_at;
                $status ??= $capture['status'] ?? null;
                $protection ??= $capture['seller_protection']['status'] ?? null;
                $categories = $categories ?: ($capture['seller_protection']['dispute_categories'] ?? []);
            } elseif (in_array($type, ['PAYMENT.CAPTURE.COMPLETED', 'charge:confirmed', 'charge:resolved'], true)) {
                $captured ??= $event->created_at;
            }
        }

        $reversals = $events
            ->filter(fn ($e) => in_array($e->event_type, ['PAYMENT.CAPTURE.REVERSED', 'PAYMENT.CAPTURE.REFUNDED', 'PAYMENT.CAPTURE.DENIED'], true))
            ->map(fn ($e) => [
                'at' => $this->time($e->payload['resource']['update_time'] ?? null) ?? $e->created_at,
                'label' => match ($e->event_type) {
                    'PAYMENT.CAPTURE.REVERSED' => 'PayPal reversed the payment (dispute or chargeback opened by the buyer)',
                    'PAYMENT.CAPTURE.REFUNDED' => 'Payment refunded',
                    default => 'Payment denied by PayPal',
                },
            ])
            ->values()
            ->all();

        return [
            'captured_at' => $captured,
            'capture_status' => $status ?? ($captured ? (strtolower((string) $order->payment_method) === 'paypal' ? 'COMPLETED' : 'CONFIRMED') : null),
            'seller_protection' => $protection,
            'protection_categories' => $categories,
            'reversals' => $reversals,
        ];
    }

    /**
     * One entry per in-game claim, built from the order items (claimed_at and claim_ip are written for every item a
     * claim hands out), each with the claim event that recorded it. Before 2026-11-28 one claim of several orders was
     * logged only on the first order, so the event is also looked for on the player's other orders.
     */
    private function claims(Order $order): array
    {
        $claimed = $order->orderItems->filter(fn ($i) => $i->claimed);
        if ($claimed->isEmpty()) {
            return [];
        }

        $claimEvents = OrderEvent::where('event_type', 'PLAYER.ORDER.CLAIMED')
            ->whereIn('order_id', Order::where('username', $order->username)->select('id'))
            ->orderBy('created_at')
            ->get()
            // This order's own event first; another order's only for claims logged before every order got one.
            ->sortBy(fn ($e) => $e->order_id === $order->id ? 0 : 1)
            ->values();

        return $claimed
            ->groupBy(fn ($i) => ($i->claimed_at?->timestamp ?? 0) . '|' . ($i->claim_ip ?? ''))
            ->map(function (Collection $items) use ($order, $claimEvents) {
                $first = $items->first();
                $at = $first->claimed_at;
                $event = $at ? $claimEvents->first(function ($e) use ($at, $first, $order) {
                    $when = $this->time($e->payload['claimed_at'] ?? null) ?? $e->created_at;
                    $sameIp = empty($first->claim_ip) || ($e->payload['claim_ip'] ?? null) === $first->claim_ip;

                    return $sameIp && abs($when->diffInSeconds($at, false)) <= self::CLAIM_MATCH_SECONDS
                        && ($e->order_id === $order->id || !isset($e->payload['claim_orders']) || in_array($order->id, $e->payload['claim_orders']));
                }) : null;

                $otherOrders = collect($event->payload['claim_orders'] ?? [])
                    ->reject(fn ($id) => (int) $id === $order->id)
                    ->values()->all();

                return [
                    'at' => $at,
                    'ip' => $first->claim_ip,
                    'account' => $event->payload['claimed_by'] ?? $order->username,
                    'order_items' => $items->values(),
                    'event' => $event,
                    'event_on_other_order' => $event && $event->order_id !== $order->id ? $event->order_id : null,
                    'other_orders' => $otherOrders,
                    'delivered' => [],
                ];
            })
            ->sortBy(fn ($c) => $c['at']?->timestamp ?? 0)
            ->values()
            ->all();
    }

    /**
     * The game items each claim handed out. Claim events since 2026-11-28 store them; for older claims they are
     * worked out from the product as it is set up now ('from_listing' => true).
     */
    private function attachDeliveredItems(Order $order, array &$claims): void
    {
        $ids = [];
        foreach ($claims as $k => $claim) {
            $exact = $claim['event'] && $claim['event']->order_id === $order->id ? ($claim['event']->payload['items'] ?? null) : null;
            $lines = [];
            if (is_array($exact)) {
                foreach ($exact as $line) {
                    $lines[] = ['item_id' => (int) ($line['item_id'] ?? 0), 'qty' => (int) ($line['qty'] ?? 0)];
                }
            } else {
                foreach ($claim['order_items'] as $item) {
                    $product = $item->product;
                    if (!$product) {
                        continue;
                    }
                    if ($product->bundleItems->isNotEmpty()) {
                        foreach ($product->bundleItems as $b) {
                            $lines[] = ['item_id' => (int) $b->item_id, 'qty' => (int) $b->qty_unit * (int) $item->qty_units];
                        }
                    } elseif ($product->item_id) {
                        $lines[] = ['item_id' => (int) $product->item_id, 'qty' => (int) $item->total_qty];
                    }
                }
            }
            // Same item twice in one claim (e.g. two products with the same reward) shows once.
            $merged = [];
            foreach ($lines as $line) {
                $merged[$line['item_id']] = ($merged[$line['item_id']] ?? 0) + $line['qty'];
                $ids[] = $line['item_id'];
            }
            $claims[$k]['delivered'] = $merged;
            $claims[$k]['from_listing'] = !is_array($exact);
        }

        $names = $this->itemNames(array_unique($ids));
        foreach ($claims as $k => $claim) {
            $claims[$k]['delivered'] = collect($claim['delivered'])
                ->map(fn ($qty, $id) => ['item_id' => $id, 'name' => $names[$id] ?? null, 'qty' => $qty])
                ->values()
                ->all();
        }
    }

    /** Game item names from the published wiki data, when there is one. */
    private function itemNames(array $ids): array
    {
        try {
            return $this->wiki->items($ids)->map(fn ($i) => $i->name)->all();
        } catch (\Throwable $e) {
            return [];
        }
    }

    private function timeline(Order $order, Collection $events, array $payment, array $claims): array
    {
        $rows = [['at' => $order->created_at, 'label' => 'Order placed on the website store for game account "' . $order->username . '"'
            . ($order->checkout_ip ? ' from IP ' . $order->checkout_ip : '')
            . ($order->terms_accepted_at ? '; store terms accepted' : '')]];

        $approved = $events->firstWhere('event_type', 'CHECKOUT.ORDER.APPROVED');
        if ($approved) {
            // When PayPal told us (the resource's create_time is when the PayPal order was made, not approved).
            $rows[] = ['at' => $approved->created_at, 'label' => 'Buyer approved the payment on PayPal'];
        }
        if ($payment['captured_at']) {
            $rows[] = ['at' => $payment['captured_at'], 'label' => (strtolower((string) $order->payment_method) === 'paypal' ? 'Payment captured' : 'Payment confirmed') . ' (' . ($payment['capture_status'] ?? 'completed') . ')'];
        }
        foreach ($claims as $claim) {
            if ($claim['at']) {
                $rows[] = ['at' => $claim['at'], 'label' => 'Items delivered in game to account "' . $claim['account'] . '"' . ($claim['ip'] ? ' (IP ' . $claim['ip'] . ')' : '')];
            }
        }
        foreach ($payment['reversals'] as $r) {
            $rows[] = ['at' => $r['at'], 'label' => $r['label']];
        }

        usort($rows, fn ($a, $b) => $a['at'] <=> $b['at']);

        return $rows;
    }

    private function time($value): ?Carbon
    {
        if (!$value) {
            return null;
        }
        try {
            return Carbon::parse(is_array($value) ? ($value['date'] ?? null) : $value)->setTimezone(config('app.timezone'));
        } catch (\Throwable $e) {
            return null;
        }
    }
}
