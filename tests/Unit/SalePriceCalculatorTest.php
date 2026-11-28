<?php

namespace Tests\Unit;

use App\Services\Store\SalePriceCalculator;
use PHPUnit\Framework\TestCase;

/**
 * Store sale pricing rules (docs/discounts-plan.md, section 4). Run: vendor/bin/phpunit
 */
class SalePriceCalculatorTest extends TestCase
{
    private static function product(array $over = []): array
    {
        return array_merge(['id' => 10, 'category_id' => 3, 'price' => 10.00, 'no_sale' => false], $over);
    }

    private static function sale(array $rules, array $over = []): array
    {
        return array_merge(['id' => 1, 'name' => 'Black Friday', 'priority' => 0, 'rules' => $rules], $over);
    }

    private static function rule(string $scope, ?int $target, string $type, ?float $value = null): array
    {
        return ['scope' => $scope, 'target_id' => $target, 'type' => $type, 'value' => $value];
    }

    public function test_no_sales_gives_full_price(): void
    {
        $q = SalePriceCalculator::quote(self::product(), []);
        $this->assertSame(10.0, $q->final);
        $this->assertFalse($q->isDiscounted());
        $this->assertNull($q->saleId);
        $this->assertSame(0, $q->toArray()['percent_off']);
    }

    public function test_store_category_and_product_rules_apply(): void
    {
        $this->assertSame(8.0, SalePriceCalculator::quote(self::product(), [self::sale([self::rule('store', null, 'percent', 20)])])->final);
        $this->assertSame(7.0, SalePriceCalculator::quote(self::product(), [self::sale([self::rule('category', 3, 'percent', 30)])])->final);
        $this->assertSame(6.0, SalePriceCalculator::quote(self::product(), [self::sale([self::rule('product', 10, 'percent', 40)])])->final);
    }

    public function test_rules_for_other_targets_do_not_apply(): void
    {
        $sale = self::sale([self::rule('category', 4, 'percent', 30), self::rule('product', 11, 'percent', 40)]);
        $this->assertFalse(SalePriceCalculator::quote(self::product(), [$sale])->isDiscounted());
        $this->assertFalse(SalePriceCalculator::quote(self::product(['category_id' => null]), [$sale])->isDiscounted());
    }

    public function test_lowest_price_wins_and_discounts_do_not_stack(): void
    {
        $sale = self::sale([self::rule('store', null, 'percent', 20), self::rule('category', 3, 'percent', 30), self::rule('product', 10, 'percent', 10)]);
        $q = SalePriceCalculator::quote(self::product(), [$sale]);
        $this->assertSame(7.0, $q->final);
        $this->assertSame(30, $q->percentLabel());
        $this->assertSame('category', $q->ruleScope);
        $this->assertSame('percent', $q->ruleType);
    }

    public function test_best_price_across_overlapping_sales(): void
    {
        $winter = self::sale([self::rule('store', null, 'percent', 15)], ['id' => 1, 'name' => 'Winter']);
        $xmas = self::sale([self::rule('category', 3, 'percent', 25)], ['id' => 2, 'name' => 'Christmas']);
        $q = SalePriceCalculator::quote(self::product(), [$winter, $xmas]);
        $this->assertSame(7.5, $q->final);
        $this->assertSame(2, $q->saleId);
        $this->assertSame('Christmas', $q->saleName);
    }

    public function test_equal_price_goes_to_higher_priority_sale(): void
    {
        $a = self::sale([self::rule('store', null, 'percent', 20)], ['id' => 1, 'priority' => 0]);
        $b = self::sale([self::rule('store', null, 'percent', 20)], ['id' => 2, 'priority' => 5]);
        $this->assertSame(2, SalePriceCalculator::quote(self::product(), [$a, $b])->saleId);
        $this->assertSame(2, SalePriceCalculator::quote(self::product(), [$b, $a])->saleId);
    }

    public function test_no_sale_product_only_takes_product_rules(): void
    {
        $p = self::product(['no_sale' => true]);
        $this->assertFalse(SalePriceCalculator::quote($p, [self::sale([self::rule('store', null, 'percent', 50), self::rule('category', 3, 'percent', 50)])])->isDiscounted());
        $this->assertSame(9.0, SalePriceCalculator::quote($p, [self::sale([self::rule('store', null, 'percent', 50), self::rule('product', 10, 'percent', 10)])])->final);
    }

    public function test_product_exclusion_drops_broader_rules_of_that_sale(): void
    {
        $sale = self::sale([self::rule('store', null, 'percent', 20), self::rule('category', 3, 'percent', 30), self::rule('product', 10, 'exclude')]);
        $this->assertFalse(SalePriceCalculator::quote(self::product(), [$sale])->isDiscounted());
        // other products are still discounted
        $this->assertSame(7.0, SalePriceCalculator::quote(self::product(['id' => 11]), [$sale])->final);
    }

    public function test_product_rule_still_applies_when_product_is_excluded(): void
    {
        $sale = self::sale([self::rule('store', null, 'percent', 50), self::rule('product', 10, 'exclude'), self::rule('product', 10, 'percent', 10)]);
        $this->assertSame(9.0, SalePriceCalculator::quote(self::product(), [$sale])->final);
    }

    public function test_category_exclusion_drops_store_rule_but_keeps_category_rule_of_other_sale(): void
    {
        $sale = self::sale([self::rule('store', null, 'percent', 20), self::rule('category', 3, 'exclude')]);
        $this->assertFalse(SalePriceCalculator::quote(self::product(), [$sale])->isDiscounted());
        $this->assertSame(8.0, SalePriceCalculator::quote(self::product(['category_id' => 4]), [$sale])->final);

        // an exclusion only affects its own sale
        $other = self::sale([self::rule('store', null, 'percent', 10)], ['id' => 2]);
        $this->assertSame(9.0, SalePriceCalculator::quote(self::product(), [$sale, $other])->final);
    }

    public function test_percent_cap_and_invalid_percent_ignored(): void
    {
        $this->assertSame(1.0, SalePriceCalculator::quote(self::product(), [self::sale([self::rule('store', null, 'percent', 90)])])->final);
        foreach ([90.01, 95, 100, 500, 0, -10] as $bad) {
            $this->assertFalse(SalePriceCalculator::quote(self::product(), [self::sale([self::rule('store', null, 'percent', $bad)])])->isDiscounted(), "percent $bad");
        }
    }

    public function test_fixed_price(): void
    {
        $this->assertSame(4.99, SalePriceCalculator::quote(self::product(), [self::sale([self::rule('product', 10, 'fixed_price', 4.99)])])->final);
        // not below the full price, or more than 90% off: ignored
        foreach ([10.00, 12.00, 0.99, 0] as $bad) {
            $this->assertFalse(SalePriceCalculator::quote(self::product(), [self::sale([self::rule('product', 10, 'fixed_price', $bad)])])->isDiscounted(), "fixed $bad");
        }
        $this->assertSame(1.0, SalePriceCalculator::quote(self::product(), [self::sale([self::rule('product', 10, 'fixed_price', 1.00)])])->final);
        // only for product rules
        $this->assertFalse(SalePriceCalculator::quote(self::product(), [self::sale([self::rule('store', null, 'fixed_price', 5)])])->isDiscounted());
        $this->assertFalse(SalePriceCalculator::quote(self::product(), [self::sale([self::rule('category', 3, 'fixed_price', 5)])])->isDiscounted());
    }

    public function test_rounding_is_half_up_in_cents(): void
    {
        // 9.99 * 0.5 = 4.995 -> 5.00
        $this->assertSame(5.0, SalePriceCalculator::quote(self::product(['price' => 9.99]), [self::sale([self::rule('store', null, 'percent', 50)])])->final);
        // 19.99 * 0.7 = 13.993 -> 13.99
        $this->assertSame(13.99, SalePriceCalculator::quote(self::product(['price' => 19.99]), [self::sale([self::rule('store', null, 'percent', 30)])])->final);
        // 33.33% of 3.00 -> 2.0001 -> 2.00
        $this->assertSame(2.0, SalePriceCalculator::quote(self::product(['price' => 3.00]), [self::sale([self::rule('store', null, 'percent', 33.33)])])->final);
    }

    public function test_tiny_prices_never_reach_zero(): void
    {
        $q = SalePriceCalculator::quote(self::product(['price' => 0.01]), [self::sale([self::rule('store', null, 'percent', 90)])]);
        $this->assertFalse($q->isDiscounted());
        $this->assertSame(0.01, $q->final);
        $q = SalePriceCalculator::quote(self::product(['price' => 0.05]), [self::sale([self::rule('store', null, 'percent', 90)])]);
        $this->assertSame(0.01, $q->final);
    }

    public function test_percent_off_and_array_shape(): void
    {
        $q = SalePriceCalculator::quote(self::product(['price' => 19.99]), [self::sale([self::rule('store', null, 'percent', 30)])]);
        $this->assertSame(30.02, $q->percentOff());
        $this->assertSame(['price' => 13.99, 'original_price' => 19.99, 'percent_off' => 30, 'sale_id' => 1, 'sale_name' => 'Black Friday'], $q->toArray());
    }
}
