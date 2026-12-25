<?php

namespace App\Support;

use App\Enums\PriceMode;

class SellingPrice
{
    /**
     * The new selling price. A worked-out price is rounded up to a whole taka, a typed one stays as it is.
     *
     * @param  string  $typed  the profit in taka, the profit in % of the cost, or the price itself
     * @param  string|null  $average  what one costs on average after the purchase
     * @return string|null null when the typed value is wrong, or the average is needed and not known
     */
    public static function from(PriceMode $mode, string $typed, string $current, ?string $average): ?string
    {
        if ($mode === PriceMode::Keep) {
            return $current;
        }

        if ($mode === PriceMode::Typed) {
            return Money::parse($typed);
        }

        $profit = Money::parseOrZero($mode === PriceMode::Percent ? preg_replace('/\s*%\s*$/', '', $typed) : $typed);

        if ($profit === null || $average === null) {
            return null;
        }

        return Money::parse(bcceil($mode === PriceMode::Profit
            ? bcadd($average, $profit, 2)
            : bcdiv(bcmul($average, bcadd('100', $profit, 2), 4), '100', 6)));
    }
}
