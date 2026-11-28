<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Order;
use App\Services\Orders\DisputeEvidence;
use App\Models\OrderItem;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Illuminate\View\View;

class OrderController extends Controller
{
    public function index(Request $request): View
    {
        $query = Order::with('orderItems.product', 'sale');

        // Filter by status
        if ($request->filled('status')) {
            $query->where('status', $request->status);
        }

        // Filter by claim state (derived from items)
        if ($request->filled('claim_state')) {
            $claimState = $request->claim_state;
            if ($claimState === 'unclaimed') {
                $query->whereHas('orderItems', function($q) {
                    $q->where('claimed', false);
                })->whereDoesntHave('orderItems', function($q) {
                    $q->where('claimed', true);
                });
            } elseif ($claimState === 'fully_claimed') {
                $query->whereHas('orderItems')
                      ->whereDoesntHave('orderItems', function($q) {
                          $q->where('claimed', false);
                      });
            } elseif ($claimState === 'partially_claimed') {
                $query->whereHas('orderItems', function($q) {
                    $q->where('claimed', true);
                })->whereHas('orderItems', function($q) {
                    $q->where('claimed', false);
                });
            }
        }

        // Filter by username
        if ($request->filled('username')) {
            $query->where('username', 'like', '%' . $request->username . '%');
        }

        // Filter by date range
        if ($request->filled('date_from')) {
            $query->whereDate('created_at', '>=', $request->date_from);
        }

        if ($request->filled('date_to')) {
            $query->whereDate('created_at', '<=', $request->date_to);
        }

        $orders = $query->orderBy('created_at', 'desc')->paginate(20);

        return view('admin.orders.index', compact('orders'));
    }

    public function show(Order $order): View
    {
        $order->load('orderItems.product');
        return view('admin.orders.show', compact('order'));
    }

    public function generateDisputeResponse(Order $order, Request $request, DisputeEvidence $evidence)
    {
        $claimTypes = [
            'item_not_received'    => 'Item Not Received',
            'unauthorized'         => 'Unauthorized Purchase',
            'significantly_not_as_described' => 'Item Significantly Not as Described',
            'duplicate'            => 'Duplicate Transaction',
            'subscription_cancelled' => 'Cancelled Subscription / Recurring Charge',
            'general'              => 'General Dispute',
        ];

        $data = $request->validate([
            'claim_type'   => 'nullable|string|in:' . implode(',', array_keys($claimTypes)),
            'case_id'      => 'nullable|string|max:64',
            'dispute_date' => 'nullable|date',
            'notes'        => 'nullable|string|max:5000',
        ]);

        $claimTypeKey   = $data['claim_type'] ?? 'general';
        $claimTypeLabel = $claimTypes[$claimTypeKey];

        $order->load(['orderItems.product.bundleItems', 'events', 'sale']);

        $pdf = Pdf::loadView('admin.orders.dispute-response-pdf', [
            'order'          => $order,
            'claimTypeKey'   => $claimTypeKey,
            'claimTypeLabel' => $claimTypeLabel,
            'caseId'         => trim((string) ($data['case_id'] ?? '')),
            'disputeDate'    => !empty($data['dispute_date']) ? \Carbon\Carbon::parse($data['dispute_date']) : null,
            'notes'          => trim((string) ($data['notes'] ?? '')),
            'evidence'       => $evidence->build($order),
            'generatedAt'    => now(),
        ])->setPaper('a4', 'portrait');

        $filename = 'dispute-response-order-' . $order->id . '-' . $claimTypeKey . '.pdf';

        return $pdf->download($filename);
    }

    public function store(Request $request)
    {
        $request->validate([
            'username' => 'required|string|max:50',
            'amount' => 'required|numeric|min:0',
            'payment_method' => 'required|string',
            'products' => 'required|array',
            'products.*.id' => 'required|exists:products,id',
            'products.*.quantity' => 'required|integer|min:1',
        ]);

        $order = Order::create([
            'username' => $request->username,
            'amount' => $request->amount,
            'payment_method' => $request->payment_method,
            'status' => 'paid',
            'currency' => 'USD',
            'payment_id' => 'MANUAL-' . strtoupper(bin2hex(random_bytes(4))),
        ]);

        foreach ($request->products as $item) {
            $product = \App\Models\Product::find($item['id']);
            $order->items()->create([
                'product_id' => $product->id,
                'product_name' => $product->product_name,
                'price' => $product->price,
                'qty_units' => $product->qty_unit,
                'total_qty' => $product->qty_unit * $item['quantity'],
                'claimed' => false,
            ]);
        }

        return redirect()->route('admin.orders.index')->with('success', 'Order created successfully.');
    }
}