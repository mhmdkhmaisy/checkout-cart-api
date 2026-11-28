<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Product;
use App\Services\Store\StorePricing;
use Illuminate\Http\JsonResponse;

class ProductController extends Controller
{
    /**
     * Active products. price is the full price (unchanged meaning); sale_price, original_price and percent_off
     * give the price right now when a store sale is live (sale_price is null otherwise).
     */
    public function index(StorePricing $pricing): JsonResponse
    {
        $products = Product::active()
            ->select('id', 'product_name', 'item_id', 'qty_unit', 'price', 'is_active', 'category_id', 'no_sale')
            ->orderBy('product_name')
            ->get();

        $quotes = $pricing->quotes($products);

        return response()->json([
            'products' => $products->map(function (Product $product) use ($quotes) {
                $quote = $quotes[$product->id];

                return [
                    'id' => $product->id,
                    'product_name' => $product->product_name,
                    'item_id' => $product->item_id,
                    'qty_unit' => $product->qty_unit,
                    'price' => $product->price,
                    'is_active' => $product->is_active,
                    'original_price' => $quote->original,
                    'sale_price' => $quote->isDiscounted() ? $quote->final : null,
                    'percent_off' => $quote->isDiscounted() ? $quote->percentLabel() : 0,
                ];
            })->values(),
        ]);
    }
}
