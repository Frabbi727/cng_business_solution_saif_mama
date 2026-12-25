<?php

use App\Enums\DiscountType;
use App\Support\BillTotals;
use App\Support\Money;

/** @return array<string, mixed> */
function billLine(string $qty, string $price, ?DiscountType $type = null, string $value = '0'): array
{
    return ['qty' => $qty, 'unit_price' => $price, 'discount_type' => $type, 'discount_value' => $value];
}

it('takes 10% off the line and then a flat 50 off the bill', function () {
    $bill = BillTotals::for([billLine('10', '650', DiscountType::Percent, '10')], DiscountType::Flat, '50');

    expect($bill)->subtotal->toBe('5850.00')->discount_amount->toBe('50.00')->total->toBe('5800.00')
        ->and($bill['lines'][0])->toBe(['gross' => '6500.00', 'discount_amount' => '650.00', 'bill_discount_share' => '50.00', 'line_total' => '5800.00']);
});

it('shares the bill discount to the paisa', function (DiscountType $type, string $value) {
    $bill = BillTotals::for([billLine('3', '33.33'), billLine('1.5', '10.01'), billLine('1', '0.01')], $type, $value);

    expect(Money::sum(array_column($bill['lines'], 'bill_discount_share')))->toBe($bill['discount_amount'])
        ->and(Money::sum(array_column($bill['lines'], 'line_total')))->toBe($bill['total']);
    foreach ($bill['lines'] as $line) {
        expect(Money::compare($line['line_total'], '0'))->toBeGreaterThanOrEqual(0);
    }
})->with([[DiscountType::Percent, '7.77'], [DiscountType::Percent, '99.99'], [DiscountType::Flat, '100'], [DiscountType::Percent, '100']]);

it('marks a discount that is more than the price', function () {
    expect(BillTotals::for([billLine('1', '10', DiscountType::Flat, '11')], null, '0')['lines'][0]['discount_amount'])->toBeNull()
        ->and(BillTotals::for([billLine('1', '10')], DiscountType::Flat, '11')['discount_amount'])->toBeNull();
});

it('is zero for an empty bill and for one given away', function () {
    expect(BillTotals::for([], DiscountType::Percent, '5')['total'])->toBe('0.00')
        ->and(BillTotals::for([billLine('2', '5', DiscountType::Percent, '100')], DiscountType::Percent, '5')['total'])->toBe('0.00');
});
