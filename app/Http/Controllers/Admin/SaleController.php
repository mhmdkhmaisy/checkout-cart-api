<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Category;
use App\Models\Order;
use App\Models\Product;
use App\Models\StoreSale;
use App\Models\StoreSaleRule;
use App\Services\Store\SalePriceCalculator;
use App\Support\StoreThemes;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * Store sales admin (/admin/sales): themed discount campaigns and their rules. Plan: docs/discounts-plan.md, section 7.
 */
class SaleController extends Controller
{
    /** The admin form warns when a product would lose more than this percent. */
    private const WARN_PERCENT = 70;

    public function index(): View
    {
        $sales = StoreSale::withCount('rules')->orderByDesc('starts_at')->get();

        $stats = Order::where('status', 'paid')->whereNotNull('sale_id')
            ->selectRaw('sale_id, COUNT(*) AS orders, SUM(amount) AS revenue, SUM(discount_amount) AS discount')
            ->groupBy('sale_id')->get()->keyBy('sale_id');

        $overlaps = [];
        foreach ($sales as $sale) {
            $overlaps[$sale->id] = $this->overlapping($sale->starts_at, $sale->ends_at, $sale->id)->pluck('name')->all();
        }

        return view('admin.sales.index', compact('sales', 'stats', 'overlaps'));
    }

    public function create(): View
    {
        $start = now()->addHour()->startOfHour();
        $sale = new StoreSale([
            'theme' => 'black_friday',
            'starts_at' => $start,
            'ends_at' => $start->copy()->addDays(3),
            'is_active' => true,
            'priority' => 0,
            'show_countdown' => true,
        ]);

        return view('admin.sales.form', $this->formData($sale, []));
    }

    public function store(Request $request): RedirectResponse
    {
        [$data, $rules] = $this->validated($request);

        $sale = DB::transaction(function () use ($data, $rules) {
            $sale = StoreSale::create($data);
            $sale->rules()->createMany($rules);

            return $sale;
        });

        Log::info('Store sale created', ['sale_id' => $sale->id, 'name' => $sale->name, 'by' => $request->user()?->username]);

        return redirect()->route('admin.sales.edit', $sale)->with('success', "Sale \"{$sale->name}\" saved.");
    }

    public function edit(StoreSale $sale): View
    {
        $rules = $sale->rules()->orderBy('id')->get()->map(fn ($r) => [
            'scope' => $r->scope, 'target_id' => $r->target_id, 'type' => $r->type, 'value' => $r->value,
        ])->all();

        return view('admin.sales.form', $this->formData($sale, $rules));
    }

    public function update(Request $request, StoreSale $sale): RedirectResponse
    {
        [$data, $rules] = $this->validated($request);

        DB::transaction(function () use ($sale, $data, $rules) {
            $sale->update($data);
            $sale->rules()->delete();
            $sale->rules()->createMany($rules);
        });

        Log::info('Store sale updated', ['sale_id' => $sale->id, 'name' => $sale->name, 'by' => $request->user()?->username]);

        return redirect()->route('admin.sales.edit', $sale)->with('success', "Sale \"{$sale->name}\" saved.");
    }

    public function destroy(Request $request, StoreSale $sale): RedirectResponse
    {
        $sale->delete(); // soft delete: orders keep their sale_id and the name stays readable
        Log::info('Store sale deleted', ['sale_id' => $sale->id, 'name' => $sale->name, 'by' => $request->user()?->username]);

        return redirect()->route('admin.sales.index')->with('success', "Sale \"{$sale->name}\" deleted.");
    }

    /** Copy a sale and its rules (next year's Black Friday): switched off, dates moved a year on if it has ended. */
    public function duplicate(StoreSale $sale): RedirectResponse
    {
        $copy = DB::transaction(function () use ($sale) {
            $copy = $sale->replicate(['announced_at']);
            $copy->name = mb_substr($sale->name . ' (copy)', 0, 100);
            $copy->is_active = false;
            if ($sale->ends_at->isPast()) {
                $copy->starts_at = $sale->starts_at->copy()->addYear();
                $copy->ends_at = $sale->ends_at->copy()->addYear();
            }
            $copy->save();
            foreach ($sale->rules as $rule) {
                $copy->rules()->create($rule->only(['scope', 'target_id', 'type', 'value']));
            }

            return $copy;
        });

        return redirect()->route('admin.sales.edit', $copy)
            ->with('success', 'Copied. The copy is switched off: check its dates, then switch it on.');
    }

    /** Live sale: ends now. Scheduled sale: switched off. */
    public function end(Request $request, StoreSale $sale): RedirectResponse
    {
        if ($sale->isLive()) {
            $sale->update(['ends_at' => now()]);
            $message = "Sale \"{$sale->name}\" ended.";
        } else {
            $sale->update(['is_active' => false]);
            $message = "Sale \"{$sale->name}\" switched off.";
        }
        Log::info('Store sale ended', ['sale_id' => $sale->id, 'by' => $request->user()?->username]);

        return back()->with('success', $message);
    }

    /**
     * Live price table for the form (unsaved rules): every product with its full price, its price under this sale
     * alone, and the warnings. POST, JSON.
     */
    public function preview(Request $request): JsonResponse
    {
        $saleId = $request->integer('sale_id') ?: null;
        $rules = $this->cleanRules($request->input('rules', []));
        $products = Product::with('category')->orderBy('sort_order')->orderBy('product_name')->get();
        $byId = $products->keyBy('id');
        $categories = Category::get(['id', 'name', 'is_active'])->keyBy('id');

        $errors = $this->ruleErrors($rules, $byId, $categories->pluck('name', 'id'));
        $sale = ['id' => $saleId ?: 0, 'name' => 'this sale', 'priority' => 0, 'rules' => $rules];

        $rows = [];
        $warnings = [];
        foreach ($products as $product) {
            $quote = SalePriceCalculator::quote([
                'id' => $product->id, 'category_id' => $product->category_id,
                'price' => (float) $product->price, 'no_sale' => (bool) $product->no_sale,
            ], [$sale]);
            $rows[] = [
                'id' => $product->id,
                'name' => $product->product_name,
                'category' => $product->category?->name,
                'active' => (bool) $product->is_active,
                'no_sale' => (bool) $product->no_sale,
                'price' => $quote->original,
                'sale_price' => $quote->isDiscounted() ? $quote->final : null,
                'percent_off' => $quote->isDiscounted() ? $quote->percentLabel() : 0,
                'rule' => $quote->isDiscounted() ? $quote->ruleScope . ' ' . $quote->ruleType : null,
            ];
            if ($quote->isDiscounted() && $product->is_active && $quote->percentOff() > self::WARN_PERCENT) {
                $warnings[] = "{$product->product_name} would be {$quote->percentLabel()}% off.";
            }
        }

        foreach ($rules as $rule) {
            if ($rule['scope'] === 'product' && isset($byId[$rule['target_id']]) && !$byId[$rule['target_id']]->is_active) {
                $warnings[] = 'A rule is for a product that is not for sale: ' . $byId[$rule['target_id']]->product_name . '.';
            }
            if ($rule['scope'] === 'category' && ($cat = $categories[$rule['target_id']] ?? null) && !$cat->is_active) {
                $warnings[] = "A rule is for a hidden category: {$cat->name}.";
            }
        }

        try {
            $starts = Carbon::parse($request->input('starts_at'));
            $ends = Carbon::parse($request->input('ends_at'));
            foreach ($this->overlapping($starts, $ends, $saleId) as $other) {
                $warnings[] = "Runs at the same time as \"{$other->name}\" ({$other->starts_at->format('M j H:i')} to {$other->ends_at->format('M j H:i')}). Each product gets the lowest price of the two.";
            }
        } catch (\Throwable $e) {
            // dates not filled in yet
        }

        $discounted = collect($rows)->where('sale_price', '!==', null)->where('active', true);

        return response()->json([
            'rows' => $rows,
            'errors' => $errors,
            'warnings' => array_values(array_unique($warnings)),
            'summary' => [
                'discounted' => $discounted->count(),
                'up_to' => (int) $discounted->max('percent_off'),
            ],
        ]);
    }

    // ---------------------------------------------------------------------------------------------------------

    private function formData(StoreSale $sale, array $rules): array
    {
        return [
            'sale' => $sale,
            'rules' => old('rules', $rules),
            'themes' => StoreThemes::THEMES,
            'categories' => Category::orderBy('name')->get(['id', 'name', 'is_active']),
            'products' => Product::orderBy('product_name')->get(['id', 'product_name', 'price', 'is_active', 'no_sale', 'category_id']),
            'timezone' => config('app.timezone'),
        ];
    }

    /** @return array{0: array, 1: array} sale fields, rules */
    private function validated(Request $request): array
    {
        $data = $request->validate([
            'name' => 'required|string|max:100',
            'theme' => 'required|in:' . implode(',', StoreThemes::keys()),
            'headline' => 'nullable|string|max:120',
            'subtitle' => 'nullable|string|max:255',
            'use_accent' => 'nullable|boolean',
            'accent_color' => ['nullable', 'regex:/^#[0-9a-fA-F]{6}$/'],
            'starts_at' => 'required|date',
            'ends_at' => 'required|date|after:starts_at',
            'priority' => 'nullable|integer|min:-100|max:100',
            'rules' => 'required|array|min:1|max:200',
            'rules.*.scope' => 'required|in:' . implode(',', StoreSaleRule::SCOPES),
            'rules.*.target_id' => 'nullable|integer',
            'rules.*.type' => 'required|in:' . implode(',', StoreSaleRule::TYPES),
            'rules.*.value' => 'nullable|numeric',
        ], [
            'rules.required' => 'Add at least one rule.',
            'ends_at.after' => 'The end must be after the start.',
        ]);

        $rules = $this->cleanRules($data['rules']);
        $products = Product::whereIn('id', collect($rules)->where('scope', 'product')->pluck('target_id'))->get()->keyBy('id');
        $errors = $this->ruleErrors($rules, $products, Category::pluck('name', 'id'));
        if (!collect($rules)->contains(fn ($r) => $r['type'] !== 'exclude')) {
            $errors[] = 'Add at least one rule that gives a discount.';
        }
        if ($errors) {
            throw ValidationException::withMessages(['rules' => $errors]);
        }

        $useAccent = $request->boolean('use_accent') || $data['theme'] === 'custom';

        return [[
            'name' => $data['name'],
            'theme' => $data['theme'],
            'headline' => $data['headline'] ?? null,
            'subtitle' => $data['subtitle'] ?? null,
            'accent_color' => $useAccent ? ($data['accent_color'] ?? null) : null,
            'starts_at' => Carbon::parse($data['starts_at']),
            'ends_at' => Carbon::parse($data['ends_at']),
            'priority' => (int) ($data['priority'] ?? 0),
            'is_active' => $request->boolean('is_active'),
            'show_countdown' => $request->boolean('show_countdown'),
        ], $rules];
    }

    /** Normalise posted rule rows (drop empty rows, cast). */
    private function cleanRules($rows): array
    {
        $rules = [];
        foreach ((array) $rows as $row) {
            $scope = $row['scope'] ?? null;
            $type = $row['type'] ?? null;
            if (!in_array($scope, StoreSaleRule::SCOPES, true) || !in_array($type, StoreSaleRule::TYPES, true)) {
                continue;
            }
            $value = $row['value'] ?? null;
            $rules[] = [
                'scope' => $scope,
                'target_id' => $scope === 'store' ? null : ((isset($row['target_id']) && $row['target_id'] !== '') ? (int) $row['target_id'] : null),
                'type' => $type,
                'value' => $type === 'exclude' || $value === null || $value === '' ? null : round((float) $value, 2),
            ];
        }

        return $rules;
    }

    /** Readable problems with the rules; empty when they can be saved. */
    private function ruleErrors(array $rules, $productsById, $categoryNames): array
    {
        $errors = [];
        foreach ($rules as $i => $rule) {
            $n = 'Rule ' . ($i + 1) . ': ';
            $product = $rule['scope'] === 'product' ? ($productsById[$rule['target_id']] ?? null) : null;

            if ($rule['scope'] === 'store' && $rule['type'] !== 'percent') {
                $errors[] = $n . 'the whole store can only take a percent off.';
                continue;
            }
            if ($rule['scope'] === 'category' && !isset($categoryNames[$rule['target_id']])) {
                $errors[] = $n . 'pick a category.';
                continue;
            }
            if ($rule['scope'] === 'category' && $rule['type'] === 'fixed_price') {
                $errors[] = $n . 'a sale price can only be set on one product.';
                continue;
            }
            if ($rule['scope'] === 'product' && !$product) {
                $errors[] = $n . 'pick a product.';
                continue;
            }
            if ($rule['type'] === 'percent') {
                if ($rule['value'] === null || $rule['value'] <= 0 || $rule['value'] > SalePriceCalculator::MAX_PERCENT) {
                    $errors[] = $n . 'the percent off must be more than 0 and at most ' . SalePriceCalculator::MAX_PERCENT . '.';
                }
            } elseif ($rule['type'] === 'fixed_price') {
                $full = (float) $product->price;
                $min = ceil($full * (100 - SalePriceCalculator::MAX_PERCENT)) / 100;
                if ($rule['value'] === null || $rule['value'] >= $full) {
                    $errors[] = $n . "the sale price of {$product->product_name} must be below its full price (\$" . number_format($full, 2) . ').';
                } elseif ($rule['value'] < $min) {
                    $errors[] = $n . "the sale price of {$product->product_name} can't be below \$" . number_format($min, 2) . ' (' . SalePriceCalculator::MAX_PERCENT . '% off).';
                }
            }
        }

        return $errors;
    }

    /** Switched-on sales whose time window crosses [starts, ends). */
    private function overlapping($starts, $ends, ?int $exceptId)
    {
        return StoreSale::where('is_active', true)
            ->when($exceptId, fn ($q) => $q->where('id', '!=', $exceptId))
            ->where('starts_at', '<', $ends)
            ->where('ends_at', '>', $starts)
            ->orderBy('starts_at')
            ->get();
    }
}
