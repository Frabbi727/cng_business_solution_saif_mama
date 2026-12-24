<?php

use App\Enums\DiscountType;
use App\Support\Discount;

it('works out a discount', function (?DiscountType $type, string $value, string $base, ?string $amount) {
    expect(Discount::amount($type, $value, $base))->toBe($amount);
})->with([
    'none' => [null, '50', '100', '0.00'],
    'flat' => [DiscountType::Flat, '50', '100', '50.00'],
    'all of it' => [DiscountType::Flat, '100', '100', '100.00'],
    'percent' => [DiscountType::Percent, '12.5', '999.99', '125.00'],
    'above the price' => [DiscountType::Flat, '100.01', '100', null],
    'above 100 percent' => [DiscountType::Percent, '100.01', '100', null],
]);
