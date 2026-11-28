<?php

namespace App\Services\Store;

/**
 * The price of one product at one moment: its full price, the price to charge and the sale that gave it.
 * Without a sale, final == original and saleId is null.
 */
final class PriceQuote
{
    public function __construct(
        public readonly float $original,
        public readonly float $final,
        public readonly ?int $saleId = null,
        public readonly ?string $saleName = null,
        public readonly ?string $ruleType = null,
        public readonly ?string $ruleScope = null,
    ) {
    }

    public function isDiscounted(): bool
    {
        return $this->saleId !== null && $this->final < $this->original;
    }

    /** Exact percent off, two decimals (stored on order items). */
    public function percentOff(): float
    {
        if (!$this->isDiscounted() || $this->original <= 0) {
            return 0.0;
        }

        return round(($this->original - $this->final) / $this->original * 100, 2);
    }

    /** Whole percent for ribbons ("-30%"). */
    public function percentLabel(): int
    {
        return (int) round($this->percentOff());
    }

    public function toArray(): array
    {
        return [
            'price' => $this->final,
            'original_price' => $this->original,
            'percent_off' => $this->isDiscounted() ? $this->percentLabel() : 0,
            'sale_id' => $this->isDiscounted() ? $this->saleId : null,
            'sale_name' => $this->isDiscounted() ? $this->saleName : null,
        ];
    }
}
