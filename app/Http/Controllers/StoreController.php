<?php

namespace App\Http\Controllers;

use App\Models\Product;
use App\Models\Category;
use App\Models\StoreAlert;
use App\Models\StoreSale;
use App\Services\Store\StorePricing;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Illuminate\Http\JsonResponse;

class StoreController extends Controller
{
    public function __construct(private StorePricing $pricing)
    {
    }

    public function index(Request $request)
    {
        // Owners can look at any sale before it starts: /store?sale_preview=<id> (docs/discounts-plan.md, section 7)
        $salePreview = false;
        if ($request->filled('sale_preview') && $request->user()?->isOwner()) {
            $previewSale = StoreSale::find($request->integer('sale_preview'));
            if ($previewSale) {
                $this->pricing->preview($previewSale);
                $salePreview = true;
            }
        }

        $query = Product::with(['category', 'bundleItems'])
            ->active()
            ->orderBy('sort_order')
            ->orderBy('product_name');

        if ($request->has('category') && $request->category !== 'all') {
            $query->where('category_id', $request->category);
        }

        $products = $query->get();
        $categories = Category::where('is_active', true)
            ->withCount('products')
            ->orderBy('name')
            ->get();

        // Get active store alerts
        $alerts = StoreAlert::active()->get();

        // Prices right now, live sales included (docs/discounts-plan.md)
        $quotes = $this->pricing->quotes($products);
        $sale = $this->pricing->featuredSale();
        
        $response = response()->view('store.index', compact('products', 'categories', 'alerts', 'quotes', 'sale', 'salePreview'));
        if ($salePreview) {
            $response->headers->set('Cache-Control', 'private, no-store');
            $response->headers->set('X-Robots-Tag', 'noindex');
        }

        return $response;
    }

    public function terms(): View
    {
        return view('store.terms');
    }

    public function setUser(Request $request): JsonResponse
    {
        $request->validate([
            'username' => ['required', 'string', 'max:50', 'regex:/^[A-Za-z0-9_ ]+$/']
        ]);

        $username = $request->input('username');
        session(['cart_user' => $username]);

        return response()->json([
            'success' => true,
            'message' => 'User set successfully',
            'username' => $username
        ]);
    }

    public function clearUser(): JsonResponse
    {
        session()->forget('cart_user');
        session()->forget('cart');

        return response()->json([
            'success' => true,
            'message' => 'User cleared successfully'
        ]);
    }

    public function addToCart(Request $request): JsonResponse
    {
        $request->validate([
            'product_id' => 'required|exists:products,id',
            'quantity' => 'integer|min:1'
        ]);

        $product = Product::with('bundleItems')->findOrFail($request->product_id);
        $quantity = $request->input('quantity', 1);

        $cart = session()->get('cart', []);

        if (isset($cart[$product->id])) {
            $cart[$product->id]['quantity'] += $quantity;
        } else {
            $cart[$product->id] = [
                'id' => $product->id,
                'name' => $product->product_name,
                'price' => $product->price,
                'quantity' => $quantity,
                'item_id' => $product->item_id,
                'qty_unit' => $product->qty_unit
            ];
        }

        session(['cart' => $cart]);
        $cart = $this->pricedCart($cart);

        return response()->json([
            'success' => true,
            'message' => 'Product added to cart',
            'cart_count' => count($cart),
            'cart' => $cart,
            'total' => number_format($this->cartTotal($cart), 2),
            'savings' => number_format($this->cartSavings($cart), 2)
        ]);
    }

    public function updateCart(Request $request): JsonResponse
    {
        $request->validate([
            'product_id' => 'required|exists:products,id',
            'quantity' => 'required|integer|min:0'
        ]);

        $cart = session()->get('cart', []);
        $productId = $request->product_id;
        $quantity = $request->quantity;

        if ($quantity <= 0) {
            unset($cart[$productId]);
        } else {
            if (isset($cart[$productId])) {
                $cart[$productId]['quantity'] = $quantity;
            }
        }

        session(['cart' => $cart]);

        $cart = $this->pricedCart($cart);
        $total = $this->cartTotal($cart);

        return response()->json([
            'success' => true,
            'message' => 'Cart updated',
            'cart_count' => count($cart),
            'cart' => $cart,
            'total' => number_format($total, 2),
            'savings' => number_format($this->cartSavings($cart), 2)
        ]);
    }

    public function removeFromCart(Request $request, $productId): JsonResponse
    {
        $cart = session()->get('cart', []);

        if (isset($cart[$productId])) {
            unset($cart[$productId]);
        }

        session(['cart' => $cart]);

        $cart = $this->pricedCart($cart);
        $total = $this->cartTotal($cart);

        return response()->json([
            'success' => true,
            'message' => 'Product removed from cart',
            'cart_count' => count($cart),
            'cart' => $cart,
            'total' => number_format($total, 2),
            'savings' => number_format($this->cartSavings($cart), 2)
        ]);
    }

    public function getCart(): JsonResponse
    {
        $cart = session()->get('cart', []);
        $cart = $this->pricedCart($cart);
        $total = $this->cartTotal($cart);

        return response()->json([
            'success' => true,
            'cart' => $cart,
            'cart_count' => count($cart),
            'total' => number_format($total, 2),
            'savings' => number_format($this->cartSavings($cart), 2),
            'username' => session('cart_user')
        ]);
    }

    public function clearCart(): JsonResponse
    {
        session()->forget('cart');

        return response()->json([
            'success' => true,
            'message' => 'Cart cleared successfully'
        ]);
    }

    /**
     * The session basket with today's prices: the session keeps the price from when the item was added, which is
     * stale once a sale starts or ends. Each line gets price (to pay), original_price, percent_off and sale_name.
     * Checkout prices again on its own (CheckoutController), so this is only what the basket shows.
     */
    private function pricedCart(array $cart): array
    {
        if (!$cart) {
            return $cart;
        }

        $products = Product::whereIn('id', array_keys($cart))->get()->keyBy('id');
        $quotes = $this->pricing->quotes($products);

        foreach ($cart as $id => $item) {
            $quote = $quotes[$id] ?? null;
            if (!$quote) {
                $cart[$id]['original_price'] = $item['price'];
                $cart[$id]['percent_off'] = 0;
                $cart[$id]['sale_name'] = null;
                continue;
            }
            $cart[$id] = array_merge($item, $quote->toArray());
            unset($cart[$id]['sale_id']);
        }

        return $cart;
    }

    private function cartTotal(array $cart): float
    {
        return round(array_reduce($cart, fn ($sum, $item) => $sum + $item['price'] * $item['quantity'], 0), 2);
    }

    private function cartSavings(array $cart): float
    {
        return round(array_reduce($cart, fn ($sum, $item) => $sum + (($item['original_price'] ?? $item['price']) - $item['price']) * $item['quantity'], 0), 2);
    }
}
