<?php

namespace App\Support;

/**
 * How much of a product, as an exact decimal string with three decimals, such as 1.5 litre.
 */
class Quantity
{
    private const HIGHEST = '999999.999';

    /**
     * Read a typed quantity. Null when it is not above zero and within the limit.
     */
    public static function parse(string $typed): ?string
    {
        $quantity = self::parseOrZero($typed);

        return $quantity === null || self::isZero($quantity) ? null : $quantity;
    }

    /**
     * Read a typed quantity that may be zero, such as a count or a low-stock level.
     */
    public static function parseOrZero(string $typed): ?string
    {
        $quantity = Digits::western(trim($typed));

        // Commas only where lakh or thousand groups have them, so 1,5 is not read as 15.
        if (preg_match('/^(\d+|\d{1,2}(,\d{2})*,\d{3}|\d{1,3}(,\d{3})+)(\.\d{1,3})?$/D', $quantity) !== 1) {
            return null;
        }

        $quantity = bcadd(str_replace(',', '', $quantity), '0', 3);

        return bccomp($quantity, self::HIGHEST, 3) > 0 ? null : $quantity;
    }

    public static function isZero(string $quantity): bool
    {
        return bccomp($quantity, '0', 3) === 0;
    }

    /**
     * For the screen: 1,20,000 or 1.5, without empty decimals.
     */
    public static function format(string $quantity): string
    {
        $isNegative = bccomp($quantity, '0', 3) < 0;
        [$whole, $decimals] = explode('.', ltrim(bcadd($quantity, '0', 3), '-'));
        $grouped = preg_replace('/(?<=\d)(?=(?:\d{2})*\d{3}$)/', ',', $whole);
        $decimals = rtrim($decimals, '0');

        return ($isNegative ? '-' : '').$grouped.($decimals === '' ? '' : '.'.$decimals);
    }
}
