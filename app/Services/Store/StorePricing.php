<?php

namespace App\Services\Store;

use App\Models\Product;
use App\Models\StoreSale;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * The one place that says what a product costs right now. The store pages, the basket and checkout all use it,
 * so the price shown and the price charged can't disagree. Rules: SalePriceCalculator. Plan: docs/discounts-plan.md.
 *
 * Live sales are read with one small query and kept for a few seconds (the app has no working cache store on
 * production, and long-running workers must still see a sale start or end).
 */
class StorePricing
{
    private const RELOAD_SECONDS = 15;

    private ?Collection $liveSales = null;
    private ?Carbon $loadedAt = null;
    private ?StoreSale $previewSale = null;

    /** Live sales with their rules. */
    public function liveSales(): Collection
    {
        if ($this->liveSales === null || $this->loadedAt === null || $this->loadedAt->diffInSeconds(now()) >= self::RELOAD_SECONDS) {
            $this->liveSales = StoreSale::live()->with('rules')->orderByDesc('priority')->orderBy('ends_at')->get();
            $this->loadedAt = now();
        }

        if ($this->previewSale) {
            return $this->liveSales->reject(fn (StoreSale $s) => $s->id === $this->previewSale->id)
                ->prepend($this->previewSale)->values();
        }

        return $this->liveSales;
    }

    /**
     * Owner preview (store page only): price this request as if the given sale were live, whatever its dates or
     * switch say, and make it the featured sale. Never used by the basket or checkout.
     */
    public function preview(StoreSale $sale): void
    {
        $sale->loadMissing('rules');
        $this->previewSale = $sale;
    }

    public function isPreviewing(): bool
    {
        return $this->previewSale !== null;
    }

    /** The sale that owns the store's banner/theme: highest priority, then ending soonest. */
    public function featuredSale(): ?StoreSale
    {
        return $this->liveSales()->first();
    }

    public function quote(Product $product): PriceQuote
    {
        return SalePriceCalculator::quote(self::productData($product), $this->salesData());
    }

    /**
     * @param iterable<Product> $products
     * @return array<int, PriceQuote> keyed by product id
     */
    public function quotes(iterable $products): array
    {
        $sales = $this->salesData();
        $quotes = [];
        foreach ($products as $product) {
            $quotes[$product->id] = SalePriceCalculator::quote(self::productData($product), $sales);
        }

        return $quotes;
    }

    /** Forget the loaded sales (after an admin change in the same request, and in tests). */
    public function refresh(): void
    {
        $this->liveSales = null;
        $this->loadedAt = null;
        $this->previewSale = null;
    }

    private function salesData(): array
    {
        return $this->liveSales()->map(fn (StoreSale $sale) => [
            'id' => $sale->id,
            'name' => $sale->name,
            'priority' => $sale->priority,
            'rules' => $sale->rules->map(fn ($rule) => [
                'scope' => $rule->scope,
                'target_id' => $rule->target_id,
                'type' => $rule->type,
                'value' => $rule->value === null ? null : (float) $rule->value,
            ])->all(),
        ])->all();
    }

    private static function productData(Product $product): array
    {
        return [
            'id' => $product->id,
            'category_id' => $product->category_id,
            'price' => (float) $product->price,
            'no_sale' => (bool) $product->no_sale,
        ];
    }
}
