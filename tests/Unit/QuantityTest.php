<?php

use App\Support\Quantity;

it('reads quantities the way people type them', function (string $typed, string $expected) {
    expect(Quantity::parse($typed))->toBe($expected);
})->with([['10', '10.000'], ['১০', '10.000'], ['১.৫', '1.500'], ['1.5', '1.500'], [' 0.125 ', '0.125'], ['1,500', '1500.000'], ['999999.999', '999999.999']]);

it('refuses anything that is not a positive quantity', function (string $typed) {
    expect(Quantity::parse($typed))->toBeNull();
})->with(['', '0', '0.000', '-1', '1.2345', 'abc', '1e3', '1.', '.5', '1,5', '1000000', "5\n6"]);

it('can also read zero, for a count or a low-stock level', function (string $typed, ?string $expected) {
    expect(Quantity::parseOrZero($typed))->toBe($expected);
})->with([['0', '0.000'], ['০', '0.000'], ['2.5', '2.500'], ['', null], ['-1', null]]);

it('writes quantities without empty decimals', function (string $quantity, string $expected) {
    expect(Quantity::format($quantity))->toBe($expected);
})->with([['10.000', '10'], ['1.500', '1.5'], ['0.125', '0.125'], ['0.000', '0'], ['120000.000', '1,20,000'], ['-2.500', '-2.5'], ['100', '100']]);
