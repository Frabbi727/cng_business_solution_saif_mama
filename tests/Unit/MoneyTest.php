<?php

use App\Support\Money;

it('reads amounts the way people type them', function (string $typed, string $expected) {
    expect(Money::parse($typed))->toBe($expected);
})->with([
    ['১,২০,০০০', '120000.00'], ['1,20,000', '120000.00'], ['120000.50', '120000.50'], [' ৳ 500 ', '500.00'],
    ['0.5', '0.50'], ['007', '7.00'], ['999999999.99', '999999999.99'], ['120,000', '120000.00'], ['1,23,45,678.5', '12345678.50'], ['1,500', '1500.00'],
]);

it('refuses anything that is not a positive amount', function (string $typed) {
    expect(Money::parse($typed))->toBeNull();
})->with(['0', '0.00', '-5', '1.234', 'abc', '', '1e5', '1.2.3', '.', '5.', '1000000000', '1500,50', '12,5', '1,2,3', ',500', '1,20,00', "5\n6"]);

it('writes amounts in lakh and crore groups', function (string $amount, string $expected) {
    expect(Money::format($amount))->toBe($expected);
})->with([
    ['320000.00', '৳3,20,000'], ['-1234567.50', '-৳12,34,567.50'], ['0.00', '৳0'], ['999', '৳999'],
    ['1000.05', '৳1,000.05'], ['123456789012.00', '৳1,23,45,67,89,012'], ['-0.00', '৳0'],
]);

it('calculates without rounding mistakes', function () {
    expect(Money::add('0.10', '0.20'))->toBe('0.30')
        ->and(Money::sub('100.00', '100.01'))->toBe('-0.01')
        ->and(Money::negate('5.00'))->toBe('-5.00')
        ->and(Money::negate('0.00'))->toBe('0.00')
        ->and(Money::compare('10.00', '9.99'))->toBe(1)
        ->and(Money::isZero('0.00'))->toBeTrue()
        ->and(Money::sum(['0.10', '0.20', '-0.05']))->toBe('0.25')
        ->and(Money::sum([]))->toBe('0.00');
});

it('can also read zero, for a count or a charge', function (string $typed, ?string $expected) {
    expect(Money::parseOrZero($typed))->toBe($expected);
})->with([['0', '0.00'], ['০', '0.00'], ['0.00', '0.00'], ['12.5', '12.50'], ['', null], ['-1', null], ['0.001', null]]);

it('divides an amount by weight without losing a paisa or going past any weight', function (string $total, array $weights, array $expected) {
    expect(Money::splitBy($total, $weights))->toBe($expected);
})->with([
    ['200', ['3000', '1000'], ['150.00', '50.00']],
    ['100', ['1', '1', '1'], ['33.33', '33.33', '33.34']],
    ['29.99', ['10', '10', '10', '0.01'], ['9.99', '9.99', '10.00', '0.01']],
    ['0', ['5', '5'], ['0.00', '0.00']],
    ['5', [], []],
    ['0', ['0', '0'], ['0.00', '0.00']],
]);

it('takes a share by a quantity with three decimals exactly', function () {
    expect(Money::share('0.05', '0.999', '1.998'))->toBe('0.03')->and(Money::share('100.01', '0.333', '0.999'))->toBe('33.34');
});
