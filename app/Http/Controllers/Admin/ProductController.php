<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Product;
use App\Models\Category;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\JsonResponse;

class ProductController extends Controller
{
    public function index(): View
    {
        $products = Product::with('category', 'bundleItems')->orderBy('sort_order')->orderBy('product_name')->paginate(50);
        $categories = Category::orderBy('name')->get();
        return view('admin.products.index', compact('products', 'categories'));
    }

    public function updateOrder(Request $request): JsonResponse
    {
        $request->validate([
            'order' => 'required|array',
            'order.*' => 'exists:products,id'
        ]);

        foreach ($request->order as $index => $id) {
            Product::where('id', $id)->update(['sort_order' => $index]);
        }

        return response()->json(['success' => true]);
    }

    public function create(): View
    {
        $categories = Category::orderBy('name')->get();
        return view('admin.products.create', compact('categories'));
    }

    public function store(Request $request): RedirectResponse|JsonResponse
    {
        try {
            $validated = $request->validate([
                'product_name' => 'required|string|max:100',
                'category_id' => 'nullable|exists:categories,id',
                'item_id' => 'required|integer',
                'qty_unit' => 'required|integer|min:1',
                'price' => 'required|numeric|min:0.01',
                'is_active' => 'boolean',
                'no_sale' => 'boolean'
            ]);

            $data = $validated;
            $data['is_active'] = $request->input('is_active', 0) ? 1 : 0;
            $data['no_sale'] = $request->input('no_sale', 0) ? 1 : 0;

            $product = \DB::transaction(function () use ($data, $request) {
                $product = new Product();
                $product->fill($data);
                $product->save();

                \Log::info("Product created (cached ID)", [
                    'product_id' => $product->id,
                    'product_name' => $product->product_name
                ]);

                if ($request->has('bundle_items')) {
                    foreach ($request->bundle_items as $bundleItem) {
                        if (!empty($bundleItem['item_id']) && !empty($bundleItem['qty_unit'])) {
                            $product->bundleItems()->create([
                                'item_id' => (int) $bundleItem['item_id'],
                                'qty_unit' => (int) $bundleItem['qty_unit']
                            ]);
                        }
                    }
                }

                return $product;
            });

            // Get the actual database ID by querying for the product we just created
            // We can't use refresh() because $product->id might be wrong (cached auto-increment)
            $cachedId = $product->id;
            
            // Find the product by name and most recent creation (the one we just made)
            $actualProduct = Product::where('product_name', $data['product_name'])
                ->where('item_id', $data['item_id'])
                ->orderBy('created_at', 'desc')
                ->orderBy('id', 'desc')
                ->first();
            
            if (!$actualProduct) {
                throw new \Exception('Product created but could not be found in database');
            }
            
            // If the ID changed, update product_items to use the correct ID
            if ($cachedId != $actualProduct->id) {
                \Log::warning("Product ID mismatch detected and fixed", [
                    'cached_id' => $cachedId,
                    'actual_id' => $actualProduct->id
                ]);
                
                // Update all product items with the correct product_id
                \DB::table('product_items')
                    ->where('product_id', $cachedId)
                    ->update(['product_id' => $actualProduct->id]);
            }
            
            // Use the actual product from the database
            $product = $actualProduct;

            if ($request->ajax() || $request->wantsJson()) {
                return response()->json([
                    'success' => true,
                    'message' => 'Product created successfully.',
                    'product' => $product->load('bundleItems')
                ]);
            }

            return redirect()->route('admin.products.index')
                ->with('success', 'Product created successfully.');
        } catch (\Exception $e) {
            if ($request->ajax() || $request->wantsJson()) {
                return response()->json([
                    'success' => false,
                    'message' => 'Error creating product: ' . $e->getMessage()
                ], 500);
            }
            
            return redirect()->back()
                ->withInput()
                ->with('error', 'Error creating product: ' . $e->getMessage());
        }
    }

    public function show(Product $product): View
    {
        return view('admin.products.show', compact('product'));
    }

    public function edit(Product $product): View|JsonResponse
    {
        if (request()->ajax()) {
            $product->load('category', 'bundleItems');
            return response()->json([
                'success' => true,
                'product' => $product
            ]);
        }
        
        $categories = Category::orderBy('name')->get();
        return view('admin.products.edit', compact('product', 'categories'));
    }

    public function update(Request $request, Product $product): RedirectResponse|JsonResponse
    {
        try {
            $validated = $request->validate([
                'product_name' => 'required|string|max:100',
                'category_id' => 'nullable|exists:categories,id',
                'item_id' => 'required|integer',
                'qty_unit' => 'required|integer|min:1',
                'price' => 'required|numeric|min:0.01',
                'is_active' => 'boolean',
                'no_sale' => 'boolean',
                'sort_order' => 'nullable|integer'
            ]);

            $data = $validated;
            $data['is_active'] = $request->input('is_active', 0) ? 1 : 0;
            $data['no_sale'] = $request->input('no_sale', 0) ? 1 : 0;

            \DB::transaction(function () use ($product, $data, $request) {
                $product->update($data);
                $product->bundleItems()->delete();

                if ($request->has('bundle_items')) {
                    foreach ($request->bundle_items as $bundleItem) {
                        if (!empty($bundleItem['item_id']) && !empty($bundleItem['qty_unit'])) {
                            $product->bundleItems()->create([
                                'item_id' => (int) $bundleItem['item_id'],
                                'qty_unit' => (int) $bundleItem['qty_unit']
                            ]);
                        }
                    }
                }
            });

            if ($request->ajax() || $request->wantsJson()) {
                return response()->json([
                    'success' => true,
                    'message' => 'Product updated successfully.',
                    'product' => $product->load('bundleItems')
                ]);
            }

            return redirect()->route('admin.products.index')
                ->with('success', 'Product updated successfully.');
        } catch (\Exception $e) {
            if ($request->ajax() || $request->wantsJson()) {
                return response()->json([
                    'success' => false,
                    'message' => 'Error updating product: ' . $e->getMessage()
                ], 500);
            }
            
            return redirect()->back()
                ->withInput()
                ->with('error', 'Error updating product: ' . $e->getMessage());
        }
    }

    public function destroy(Product $product): RedirectResponse|JsonResponse
    {
        try {
            if ($product->orderItems()->exists()) {
                if (request()->ajax()) {
                    return response()->json([
                        'success' => false,
                        'message' => 'Cannot delete product. It has associated order items.'
                    ], 422);
                }

                return redirect()->route('admin.products.index')
                    ->with('error', 'Cannot delete product. It has associated order items.');
            }

            $product->delete();

            if (request()->ajax()) {
                return response()->json([
                    'success' => true,
                    'message' => 'Product deleted successfully.'
                ]);
            }

            return redirect()->route('admin.products.index')
                ->with('success', 'Product deleted successfully.');
        } catch (\Exception $e) {
            if (request()->ajax()) {
                return response()->json([
                    'success' => false,
                    'message' => 'Error deleting product: ' . $e->getMessage()
                ], 500);
            }
            
            return redirect()->route('admin.products.index')
                ->with('error', 'Error deleting product: ' . $e->getMessage());
        }
    }
}