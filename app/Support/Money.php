<?php

namespace App\Support;

/**
 * Taka amounts as exact decimal strings, always with two decimals.
 */
class Money
{
    /** 99 crore 99 lakh. Far above anything the shop handles, and far below what the database can add up. */
    private const HIGHEST = '999999999.99';

    /**
     * Read a typed amount. Null when it is not a positive amount within the limit.
     */
    public static function parse(string $typed): ?string
    {
        $amount = self::parseOrZero($typed);

        return $amount === null || self::isZero($amount) ? null : $amount;
    }

    /**
     * Read a typed amount that may be zero, such as a count or a charge.
     */
    public static function parseOrZero(string $typed): ?string
    {
        $amount = str_replace(['৳', ' '], '', Digits::western(trim($typed)));

        // Commas only where lakh or thousand groups have them, so 1500,50 is not read as 1,50,050.
        if (preg_match('/^(\d+|\d{1,2}(,\d{2})*,\d{3}|\d{1,3}(,\d{3})+)(\.\d{1,2})?$/D', $amount) !== 1) {
            return null;
        }

        $amount = bcadd(str_replace(',', '', $amount), '0', 2);

        return bccomp($amount, self::HIGHEST, 2) > 0 ? null : $amount;
    }

    public static function add(string $a, string $b): string
    {
        return bcadd($a, $b, 2);
    }

    public static function sub(string $a, string $b): string
    {
        return bcsub($a, $b, 2);
    }

    public static function negate(string $amount): string
    {
        return bcsub('0', $amount, 2);
    }

    public static function compare(string $a, string $b): int
    {
        return bccomp($a, $b, 2);
    }

    public static function isZero(string $amount): bool
    {
        return bccomp($amount, '0', 2) === 0;
    }

    /**
     * @param  iterable<string>  $amounts
     */
    public static function sum(iterable $amounts): string
    {
        $total = '0.00';

        foreach ($amounts as $amount) {
            $total = bcadd($total, $amount, 2);
        }

        return $total;
    }

    /**
     * The part of an amount that belongs to a share of the whole: amount × part ÷ whole, rounded to paisa. Part and whole can be quantities.
     */
    public static function share(string $amount, string $part, string $whole): string
    {
        return bcround(bcdiv(bcmul($amount, $part, 5), $whole, 10), 2);
    }

    /**
     * Divide into equal parts of whole paisa. The last part takes the rounding.
     *
     * @return list<string>
     */
    public static function split(string $total, int $parts): array
    {
        if ($parts === 0) {
            return [];
        }

        $share = bcdiv($total, (string) $parts, 2);
        $shares = array_fill(0, $parts, $share);
        $shares[$parts - 1] = bcsub($total, bcmul($share, (string) ($parts - 1), 2), 2);

        return $shares;
    }

    /**
     * Divide by weight into whole paisa. The parts add up to the total, the last takes the rest, and none is more than its weight
     * as long as the total is not more than all weights together.
     *
     * @param  list<string>  $weights
     * @return list<string>
     */
    public static function splitBy(string $total, array $weights): array
    {
        $all = self::sum($weights);

        if (self::isZero($all)) {
            return array_fill(0, count($weights), '0.00');
        }

        $weighed = $given = '0.00';
        $parts = [];

        foreach ($weights as $weight) {
            $weighed = bcadd($weighed, $weight, 2);
            $upToHere = bcdiv(bcmul($total, $weighed, 4), $all, 2);
            $parts[] = bcsub($upToHere, $given, 2);
            $given = $upToHere;
        }

        return $parts;
    }

    /**
     * For the screen: ৳3,20,000, with paisa only when there is some.
     */
    public static function format(string $amount): string
    {
        $isNegative = self::compare($amount, '0') < 0;
        [$taka, $paisa] = explode('.', ltrim(bcadd($amount, '0', 2), '-'));
        $grouped = preg_replace('/(?<=\d)(?=(?:\d{2})*\d{3}$)/', ',', $taka);

        return ($isNegative ? '-' : '').'৳'.$grouped.($paisa === '00' ? '' : '.'.$paisa);
    }
}
