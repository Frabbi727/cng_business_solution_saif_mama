<?php

namespace App\Support;

use App\Enums\DiscountType;

class Discount
{
    /**
     * The discount in taka. Null when it is more than the price.
     */
    public static function amount(?DiscountType $type, string $value, string $base): ?string
    {
        $amount = match ($type) {
            null => '0.00',
            DiscountType::Flat => Money::add($value, '0'),
            DiscountType::Percent => bcround(bcdiv(bcmul($base, $value, 6), '100', 6), 2),
        };

        return Money::compare($amount, $base) > 0 ? null : $amount;
    }
}
