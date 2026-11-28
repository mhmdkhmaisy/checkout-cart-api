<?php

namespace App\Services\Store;

/**
 * The pricing rules of store sales, without the database (unit tested in tests/Unit/SalePriceCalculatorTest.php).
 *
 * A product's price is the lowest price any live sale gives it; discounts never stack.
 * Inside one sale:
 *  - store rules apply to every product, category rules to the products of that category,
 *    product rules to that product;
 *  - a no-sale product (products.no_sale) only takes product rules;
 *  - an exclude rule on a category drops that sale's store rules for the category's products; an exclude rule on
 *    a product drops that sale's store and category rules for it. Product rules of the sale still apply.
 * Percent rules above StoreSale::MAX_PERCENT (90) or at 0 or below are ignored, and so is a fixed price that is
 * not below the full price or would take off more than 90%. Money is worked out in cents, rounded half up.
 *
 * Sales are plain arrays:
 *   ['id' => 1, 'name' => 'Black Friday', 'priority' => 0,
 *    'rules' => [['scope' => 'store|category|product', 'target_id' => ?int, 'type' => 'percent|fixed_price|exclude', 'value' => ?float], ...]]
 */
final class SalePriceCalculator
{
    public const MAX_PERCENT = 90;

    /**
     * @param array $product ['id' => int, 'category_id' => ?int, 'price' => float, 'no_sale' => bool]
     * @param array $sales   live sales, see the class comment
     */
    public static function quote(array $product, array $sales): PriceQuote
    {
        $originalCents = self::cents($product['price']);
        $original = $originalCents / 100;
        $productId = (int) $product['id'];
        $categoryId = isset($product['category_id']) ? (int) $product['category_id'] : null;
        $noSale = !empty($product['no_sale']);

        $best = null; // [cents, priority, sale, type, scope]

        foreach ($sales as $sale) {
            $rules = $sale['rules'] ?? [];
            $productExcluded = false;
            $categoryExcluded = false;
            foreach ($rules as $rule) {
                if (($rule['type'] ?? null) !== 'exclude') {
                    continue;
                }
                if ($rule['scope'] === 'product' && (int) $rule['target_id'] === $productId) {
                    $productExcluded = true;
                } elseif ($rule['scope'] === 'category' && $categoryId !== null && (int) $rule['target_id'] === $categoryId) {
                    $categoryExcluded = true;
                }
            }

            foreach ($rules as $rule) {
                $type = $rule['type'] ?? null;
                if ($type === 'exclude' || !self::matches($rule, $productId, $categoryId, $noSale, $productExcluded, $categoryExcluded)) {
                    continue;
                }

                $cents = self::priceFor($rule, $originalCents);
                if ($cents === null) {
                    continue;
                }

                $priority = (int) ($sale['priority'] ?? 0);
                if ($best === null || $cents < $best[0] || ($cents === $best[0] && $priority > $best[1])) {
                    $best = [$cents, $priority, $sale, $type, $rule['scope']];
                }
            }
        }

        if ($best === null) {
            return new PriceQuote($original, $original);
        }

        return new PriceQuote($original, $best[0] / 100, (int) $best[2]['id'], $best[2]['name'] ?? null, $best[3], $best[4]);
    }

    private static function matches(array $rule, int $productId, ?int $categoryId, bool $noSale, bool $productExcluded, bool $categoryExcluded): bool
    {
        switch ($rule['scope'] ?? null) {
            case 'product':
                return (int) $rule['target_id'] === $productId;
            case 'category':
                return !$noSale && !$productExcluded && $categoryId !== null && (int) $rule['target_id'] === $categoryId;
            case 'store':
                return !$noSale && !$productExcluded && !$categoryExcluded;
        }

        return false;
    }

    /** The sale price in cents for one rule, or null when the rule gives no valid discount. */
    private static function priceFor(array $rule, int $originalCents): ?int
    {
        if ($originalCents <= 0 || !isset($rule['value'])) {
            return null;
        }

        if ($rule['type'] === 'percent') {
            $basis = (int) round(((float) $rule['value']) * 100); // percent in hundredths
            if ($basis <= 0 || $basis > self::MAX_PERCENT * 100) {
                return null;
            }
            $cents = intdiv($originalCents * (10000 - $basis) + 5000, 10000);
        } elseif ($rule['type'] === 'fixed_price' && ($rule['scope'] ?? null) === 'product') {
            $cents = self::cents($rule['value']);
            // never more than 90% off: at least 10% of the full price, rounded up
            if ($cents * 100 < $originalCents * (100 - self::MAX_PERCENT)) {
                return null;
            }
        } else {
            return null;
        }

        $cents = max(1, $cents);

        return $cents < $originalCents ? $cents : null;
    }

    private static function cents($amount): int
    {
        return (int) round(((float) $amount) * 100);
    }
}
