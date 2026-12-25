<?php

use App\Enums\PriceMode;
use App\Support\SellingPrice;

it('works out the selling price', function (PriceMode $mode, string $typed, ?string $average, ?string $price) {
    expect(SellingPrice::from($mode, $typed, '480.00', $average))->toBe($price);
})->with([
    'keep' => fn () => [PriceMode::Keep, '', '420.00', '480.00'],
    'taka' => fn () => [PriceMode::Profit, '80', '420.00', '500.00'],
    'percent' => fn () => [PriceMode::Percent, '20', '420.00', '504.00'],
    'percent with its sign' => fn () => [PriceMode::Percent, '২০ %', '420.00', '504.00'],
    'sign on a taka amount' => fn () => [PriceMode::Profit, '20%', '420.00', null],
    'rounded up' => fn () => [PriceMode::Percent, '20', '419.50', '504.00'],
    'no profit' => fn () => [PriceMode::Profit, '0', '420.00', '420.00'],
    'typed as it is' => fn () => [PriceMode::Typed, '499.50', null, '499.50'],
    'bangla digits' => fn () => [PriceMode::Profit, '৮০', '420.00', '500.00'],
    'typed zero' => fn () => [PriceMode::Typed, '0', '420.00', null],
    'below zero' => fn () => [PriceMode::Profit, '-5', '420.00', null],
    'no average' => fn () => [PriceMode::Percent, '20', null, null],
    'above the limit' => fn () => [PriceMode::Percent, '999999999', '420.00', null],
]);
