<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Order;
use App\Models\Product;
use App\Services\Store\StorePricing;
use App\Support\StoreTerms;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class CheckoutController extends Controller
{
    /**
     * Handle checkout request with rate limiting to prevent spam clicking
     * Throttled to 1 request per second per user
     */
    public function checkout(Request $request): JsonResponse
    {
        try {
            // Both store pages send terms_accepted once the buyer ticks the terms box; it is recorded on the order
            // (time, IP, browser, terms version) as dispute evidence, so a checkout without it is refused here too.
            if (!$request->boolean('terms_accepted')) {
                return response()->json([
                    'success' => false,
                    'error' => 'Please tick the box agreeing to the Terms & Conditions (reload the page if you do not see it), then try again.'
                ], 422);
            }

            $validated = $request->validate([
                'user_id' => 'required|string',
                'payment_method' => 'required|in:paypal,coinbase',
                'items' => 'required|array|min:1',
                'items.*.product_id' => 'required|integer',
                // name and price are still accepted for compatibility with the store pages, but ignored:
                // the name and unit price always come from the products table.
                'items.*.name' => 'nullable|string',
                'items.*.price' => 'nullable|numeric',
                'items.*.quantity' => 'required|integer|min:1',
                'currency' => 'nullable|string|in:USD,EUR,GBP'
            ]);

            $currency = $validated['currency'] ?? 'USD';

            $items = $this->priceItemsFromDatabase($validated['items']);
            if ($items instanceof JsonResponse) {
                return $items;
            }

            $totalAmount = round(collect($items)->sum(fn($item) => $item['price'] * $item['quantity']), 2);
            $originalAmount = round(collect($items)->sum(fn($item) => $item['original_price'] * $item['quantity']), 2);
            $discountAmount = round(max(0, $originalAmount - $totalAmount), 2);
            $saleId = $this->mainSaleId($items);

            if ($totalAmount <= 0) {
                return response()->json([
                    'success' => false,
                    'error' => 'Order total must be greater than zero'
                ], 422);
            }

            // Create order and order items in a transaction
            $checkoutIp = $request->ip();
            $userAgent = Str::limit((string) $request->userAgent(), 252, '...');
            $order = DB::transaction(function () use ($validated, $items, $totalAmount, $originalAmount, $discountAmount, $saleId, $currency, $checkoutIp, $userAgent) {
                // Create the order
                $order = new Order();
                $order->username = $validated['user_id'];
                $order->payment_method = $validated['payment_method'];
                $order->amount = $totalAmount;
                $order->original_amount = $originalAmount;
                $order->discount_amount = $discountAmount;
                $order->sale_id = $saleId;
                $order->currency = $currency;
                $order->status = 'pending';
                $order->payment_id = null;
                $order->checkout_ip = $checkoutIp;
                $order->checkout_user_agent = $userAgent !== '' ? $userAgent : null;
                $order->terms_accepted_at = now();
                $order->terms_version = StoreTerms::version();
                $order->save();

                Log::info("Order created (cached ID)", [
                    'order_id' => $order->id,
                    'user_id' => $validated['user_id'],
                    'amount' => $totalAmount,
                    'discount_amount' => $discountAmount,
                    'sale_id' => $saleId
                ]);

                // Create order items using the relationship
                foreach ($items as $item) {
                    $order->items()->create([
                        'product_id' => $item['product_id'],
                        'product_name' => $item['name'],
                        'price' => $item['price'],
                        'original_price' => $item['original_price'],
                        'discount_percent' => $item['discount_percent'],
                        'sale_id' => $item['sale_id'],
                        'qty_units' => $item['quantity'],
                        'total_qty' => $item['quantity'] * $item['qty_unit'],
                        'claimed' => false
                    ]);
                }

                Log::info("Order items created", [
                    'order_id' => $order->id,
                    'items_count' => count($items)
                ]);

                return $order;
            });

            // Get the actual database ID by querying for the order we just created
            // We can't use refresh() because $order->id might be wrong (cached auto-increment)
            $cachedId = $order->id;
            
            // Find the order by username and most recent creation (the one we just made)
            $actualOrder = Order::where('username', $validated['user_id'])
                ->where('status', 'pending')
                ->whereNull('payment_id')
                ->orderBy('created_at', 'desc')
                ->orderBy('id', 'desc')
                ->first();
            
            if (!$actualOrder) {
                throw new \Exception('Order created but could not be found in database');
            }
            
            // If the ID changed, update order_items to use the correct ID
            if ($cachedId != $actualOrder->id) {
                Log::warning("Order ID mismatch detected and fixed", [
                    'cached_id' => $cachedId,
                    'actual_id' => $actualOrder->id
                ]);
                
                // Update all order items with the correct order_id
                DB::table('order_items')
                    ->where('order_id', $cachedId)
                    ->update(['order_id' => $actualOrder->id]);
            }
            
            // Use the actual order from the database
            $order = $actualOrder;
            
            Log::info("Order ID verified", [
                'actual_order_id' => $order->id,
                'user_id' => $validated['user_id']
            ]);

            // Process payment based on method
            if ($validated['payment_method'] === 'paypal') {
                $paymentResponse = $this->createPayPalOrder($order, $items, $totalAmount, $currency);
            } else {
                $paymentResponse = $this->createCoinbaseCharge($order, $items, $totalAmount, $currency);
            }

            if (!$paymentResponse['success']) {
                $order->update(['status' => 'failed']);
                return response()->json([
                    'success' => false,
                    'error' => $paymentResponse['error']
                ], 400);
            }

            // Update order with payment ID
            $order->update(['payment_id' => $paymentResponse['payment_id']]);

            return response()->json([
                'success' => true,
                'order_id' => $order->id,
                'payment_url' => $paymentResponse['payment_url'],
                'payment_id' => $paymentResponse['payment_id'],
                'message' => 'Checkout initiated successfully'
            ]);

        } catch (\Illuminate\Validation\ValidationException $e) {
            return response()->json([
                'success' => false,
                'error' => 'Validation failed',
                'details' => $e->errors()
            ], 422);
        } catch (\Exception $e) {
            Log::error('Checkout error: ' . $e->getMessage(), [
                'trace' => $e->getTraceAsString()
            ]);
            return response()->json([
                'success' => false,
                'error' => 'Checkout processing failed'
            ], 500);
        }
    }

    /**
     * Replace the name and price sent by the browser with the product's own, so a buyer cannot
     * change what they pay. The price is the product's price right now, live sales included
     * (StorePricing). Returns the priced items, or a 422 response when a product does not
     * exist or is not for sale.
     */
    private function priceItemsFromDatabase(array $requestItems): array|JsonResponse
    {
        $ids = collect($requestItems)->pluck('product_id')->unique()->all();
        $products = Product::active()->whereIn('id', $ids)->get()->keyBy('id');

        $missing = array_values(array_diff($ids, $products->keys()->all()));
        if ($missing) {
            Log::warning('Checkout rejected: unknown or inactive products', ['product_ids' => $missing]);
            return response()->json([
                'success' => false,
                'error' => 'One or more items in your basket are no longer available. Please refresh the store.',
                'details' => ['unavailable_product_ids' => $missing]
            ], 422);
        }

        $quotes = app(StorePricing::class)->quotes($products->values());

        return collect($requestItems)->map(function ($item) use ($products, $quotes) {
            $product = $products[$item['product_id']];
            $quote = $quotes[$product->id];
            $price = $quote->final;

            if (isset($item['price']) && abs((float) $item['price'] - $price) >= 0.005) {
                // A sale starting or ending while the basket was open is normal; anything else is worth a look.
                $sentFullPrice = abs((float) $item['price'] - $quote->original) < 0.005;
                Log::log($sentFullPrice || $quote->isDiscounted() ? 'info' : 'warning', 'Checkout price mismatch: using the database price', [
                    'product_id' => $product->id,
                    'sent_price' => $item['price'],
                    'db_price' => $price,
                    'full_price' => $quote->original,
                    'sale_id' => $quote->isDiscounted() ? $quote->saleId : null,
                ]);
            }

            return [
                'product_id' => $product->id,
                'name' => $product->product_name,
                'price' => $price,
                'original_price' => $quote->original,
                'discount_percent' => $quote->isDiscounted() ? $quote->percentOff() : null,
                'sale_id' => $quote->isDiscounted() ? $quote->saleId : null,
                'sale_name' => $quote->isDiscounted() ? $quote->saleName : null,
                'quantity' => (int) $item['quantity'],
                'qty_unit' => (int) ($product->qty_unit ?: 1),
            ];
        })->values()->all();
    }

    /** The sale that took the most off this order, for orders.sale_id (reports). */
    private function mainSaleId(array $items): ?int
    {
        $bySale = [];
        foreach ($items as $item) {
            if ($item['sale_id']) {
                $bySale[$item['sale_id']] = ($bySale[$item['sale_id']] ?? 0) + ($item['original_price'] - $item['price']) * $item['quantity'];
            }
        }
        if (!$bySale) {
            return null;
        }
        arsort($bySale);

        return (int) array_key_first($bySale);
    }

    /** PayPal item name, with the sale in it ("Mystery Box (Black Friday -30%)"); PayPal allows 127 characters. */
    private function paypalItemName(array $item): string
    {
        $name = $item['name'];
        if ($item['sale_id']) {
            $name .= ' (' . trim(($item['sale_name'] ?? 'Sale') . ' -' . (int) round($item['discount_percent']) . '%') . ')';
        }

        return mb_substr($name, 0, 127);
    }

    private function createPayPalOrder($order, $items, $amount, $currency): array
    {
        try {
            $accessToken = $this->getPayPalAccessToken();
            
            $paypalItems = collect($items)->map(function($item) use ($currency) {
                return [
                    'name' => $this->paypalItemName($item),
                    'quantity' => (string)$item['quantity'],
                    'unit_amount' => [
                        'currency_code' => $currency,
                        'value' => number_format($item['price'], 2, '.', '')
                    ]
                ];
            })->toArray();

            $orderData = [
                'intent' => 'CAPTURE',
                'purchase_units' => [
                    [
                        'reference_id' => "order_{$order->id}",
                        'amount' => [
                            'currency_code' => $currency,
                            'value' => number_format($amount, 2, '.', ''),
                            'breakdown' => [
                                'item_total' => [
                                    'currency_code' => $currency,
                                    'value' => number_format($amount, 2, '.', '')
                                ]
                            ]
                        ],
                        'items' => $paypalItems
                    ]
                ],
                'application_context' => [
                    'return_url' => route('payment.success', ['order_id' => $order->id]),
                    'cancel_url' => route('payment.cancel', ['order_id' => $order->id]),
                    'brand_name' => config('app.name', 'RSPS Store'),
                    'landing_page' => 'BILLING',
                    'user_action' => 'PAY_NOW'
                ]
            ];

            Log::info('Creating PayPal order', [
                'order_id' => $order->id,
                'amount' => $amount,
                'currency' => $currency
            ]);

            $response = Http::withHeaders([
                'Authorization' => "Bearer {$accessToken}",
                'Content-Type' => 'application/json',
                'PayPal-Request-Id' => (string) Str::uuid(),
            ])->post($this->getPayPalApiUrl() . '/v2/checkout/orders', $orderData);

            if (!$response->successful()) {
                Log::error('PayPal order creation failed', [
                    'order_id' => $order->id,
                    'status' => $response->status(),
                    'response' => $response->json()
                ]);
                return [
                    'success' => false,
                    'error' => 'PayPal order creation failed'
                ];
            }

            $responseData = $response->json();
            $approvalUrl = collect($responseData['links'])->firstWhere('rel', 'approve')['href'] ?? null;

            Log::info('PayPal order created successfully', [
                'order_id' => $order->id,
                'paypal_order_id' => $responseData['id']
            ]);

            if (!$approvalUrl) {
                return [
                    'success' => false,
                    'error' => 'PayPal approval URL not found'
                ];
            }

            return [
                'success' => true,
                'payment_id' => $responseData['id'],
                'payment_url' => $approvalUrl
            ];

        } catch (\Exception $e) {
            Log::error('PayPal order creation error', [
                'order_id' => $order->id,
                'error' => $e->getMessage()
            ]);
            return [
                'success' => false,
                'error' => 'PayPal integration error'
            ];
        }
    }

    private function createCoinbaseCharge($order, $items, $amount, $currency): array
    {
        try {
            $chargeData = [
                'name' => "Order #{$order->id}",
                'description' => "RSPS Store Purchase - " . count($items) . " items"
                    . ($order->discount_amount > 0 ? ' (sale price)' : ''),
                'pricing_type' => 'fixed_price',
                'local_price' => [
                    'amount' => number_format($amount, 2, '.', ''),
                    'currency' => $currency
                ],
                'metadata' => [
                    'order_id' => $order->id,
                    'user_id' => $order->username
                ],
                'redirect_url' => route('payment.success', ['order_id' => $order->id]),
                'cancel_url' => route('payment.cancel', ['order_id' => $order->id])
            ];

            $response = Http::withHeaders([
                'Authorization' => 'Bearer ' . config('services.coinbase.api_key'),
                'Content-Type' => 'application/json',
                'X-CC-Api-Key' => config('services.coinbase.api_key')
            ])->post('https://api.commerce.coinbase.com/charges', $chargeData);

            if (!$response->successful()) {
                Log::error('Coinbase charge creation failed', [
                    'status' => $response->status(),
                    'response' => $response->json()
                ]);
                return [
                    'success' => false,
                    'error' => 'Coinbase charge creation failed'
                ];
            }

            $responseData = $response->json();
            
            return [
                'success' => true,
                'payment_id' => $responseData['data']['id'],
                'payment_url' => $responseData['data']['hosted_url']
            ];

        } catch (\Exception $e) {
            Log::error('Coinbase charge creation error: ' . $e->getMessage());
            return [
                'success' => false,
                'error' => 'Coinbase integration error'
            ];
        }
    }

    private function getPayPalAccessToken(): string
    {
        $response = Http::asForm()
            ->withBasicAuth(
                config('services.paypal.client_id'),
                config('services.paypal.client_secret')
            )
            ->post($this->getPayPalApiUrl() . '/v1/oauth2/token', [
                'grant_type' => 'client_credentials'
            ]);

        if (!$response->successful()) {
            Log::error('PayPal authentication failed', [
                'status' => $response->status(),
                'response' => $response->json()
            ]);
            throw new \Exception('PayPal authentication failed');
        }

        return $response->json()['access_token'];
    }

    private function getPayPalApiUrl(): string
    {
        return config('services.paypal.base_url', 'https://api-m.sandbox.paypal.com');
    }

    public function paypalSuccess(Request $request): JsonResponse
    {
        Log::info('PayPal success callback received', [
            'query_params' => $request->query()
        ]);

        $paypalOrderId = $request->query('token');
        if ($paypalOrderId) {
            $this->capturePayPalOrder($paypalOrderId);
        }

        return response()->json([
            'success' => true,
            'message' => 'PayPal payment completed successfully',
            'data' => $request->all()
        ]);
    }

    public function paypalCancel(Request $request): JsonResponse
    {
        Log::info('PayPal cancel callback received', [
            'query_params' => $request->query()
        ]);

        return response()->json([
            'success' => false,
            'message' => 'PayPal payment was cancelled',
            'data' => $request->all()
        ]);
    }

    private function capturePayPalOrder(string $paypalOrderId): void
    {
        try {
            Log::info('Attempting to capture PayPal order', [
                'paypal_order_id' => $paypalOrderId
            ]);

            $accessToken = $this->getPayPalAccessToken();
            
            $response = Http::withHeaders([
                'Authorization' => "Bearer {$accessToken}",
                'Content-Type' => 'application/json',
                'PayPal-Request-Id' => (string) Str::uuid(),
            ])->withBody('{}', 'application/json')
            ->post($this->getPayPalApiUrl() . "/v2/checkout/orders/{$paypalOrderId}/capture");

            $captureData = $response->json();

            if (isset($captureData['name']) && $captureData['name'] === 'ORDER_ALREADY_CAPTURED') {
                $captureId = $captureData['details'][0]['issue'] ?? null;
                if (!$captureId && isset($captureData['purchase_units'][0]['payments']['captures'][0]['id'])) {
                    $captureId = $captureData['purchase_units'][0]['payments']['captures'][0]['id'];
                }

                Log::warning('PayPal order already captured', [
                    'paypal_order_id' => $paypalOrderId,
                    'capture_id' => $captureId
                ]);

                $order = Order::where('payment_id', $paypalOrderId)->first();
                if ($order) {
                    $order->update([
                        'status' => 'paid',
                        'paypal_capture_id' => $captureId
                    ]);
                }
                return;
            }

            if ($response->successful()) {
                $captureId = $captureData['purchase_units'][0]['payments']['captures'][0]['id'] ?? null;

                Log::info('PayPal order captured successfully', [
                    'paypal_order_id' => $paypalOrderId,
                    'capture_id' => $captureId
                ]);

                $order = Order::where('payment_id', $paypalOrderId)->first();
                if ($order) {
                    $order->update([
                        'status' => 'paid',
                        'paypal_capture_id' => $captureId
                    ]);
                }
            } else {
                Log::error('PayPal capture failed', [
                    'paypal_order_id' => $paypalOrderId,
                    'error_response' => $captureData
                ]);
            }

        } catch (\Exception $e) {
            Log::error('PayPal capture error', [
                'paypal_order_id' => $paypalOrderId,
                'error' => $e->getMessage()
            ]);
        }
    }

    public function coinbaseSuccess(Request $request): JsonResponse
    {
        return response()->json([
            'success' => true,
            'message' => 'Coinbase payment completed successfully',
            'data' => $request->all()
        ]);
    }

    public function coinbaseCancel(Request $request): JsonResponse
    {
        return response()->json([
            'success' => false,
            'message' => 'Coinbase payment was cancelled',
            'data' => $request->all()
        ]);
    }
}
