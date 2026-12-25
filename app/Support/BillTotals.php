<?php

namespace App\Support;

use App\Enums\DiscountType;

/**
 * Works out a parts bill: each line after its own discount, then the discount on the whole bill, shared over the lines by value.
 */
class BillTotals
{
    /**
     * A discount that is more than what it is taken from is null, and counts as none.
     *
     * @param  array<int, array{qty: string, unit_price: string, discount_type: ?DiscountType, discount_value: string}>  $lines
     * @return array{lines: array<int, array{gross: string, discount_amount: ?string, bill_discount_share: string, line_total: string}>, subtotal: string, discount_amount: ?string, total: string}
     */
    public static function for(array $lines, ?DiscountType $type, string $value): array
    {
        $rows = array_map(function (array $line): array {
            $gross = bcround(bcmul($line['qty'], $line['unit_price'], 5), 2);

            return ['gross' => $gross, 'discount_amount' => Discount::amount($line['discount_type'], $line['discount_value'], $gross)];
        }, $lines);
        $nets = array_map(fn (array $row): string => Money::sub($row['gross'], $row['discount_amount'] ?? '0'), $rows);
        $subtotal = Money::sum($nets);
        $discount = Discount::amount($type, $value, $subtotal);
        $shares = array_combine(array_keys($nets), Money::splitBy($discount ?? '0.00', array_values($nets)));

        foreach ($rows as $index => $row) {
            $rows[$index] = [...$row, 'bill_discount_share' => $shares[$index], 'line_total' => Money::sub($nets[$index], $shares[$index])];
        }

        return ['lines' => $rows, 'subtotal' => $subtotal, 'discount_amount' => $discount, 'total' => Money::sub($subtotal, $discount ?? '0')];
    }
}
