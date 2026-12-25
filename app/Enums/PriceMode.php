<?php

namespace App\Enums;

/**
 * How the owner sets the selling price while buying a product.
 */
enum PriceMode: string
{
    case Keep = 'keep';
    case Profit = 'profit';
    case Percent = 'percent';
    case Typed = 'typed';

    /**
     * @param  string  $amount  the present price, for keeping it
     */
    public function label(string $amount = ''): string
    {
        return __("parts.price_{$this->value}", ['amount' => $amount]);
    }

    /**
     * Whether the price is worked out from the average cost.
     */
    public function needsAverage(): bool
    {
        return $this === self::Profit || $this === self::Percent;
    }
}
