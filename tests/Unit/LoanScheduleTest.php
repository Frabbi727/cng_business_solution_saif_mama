<?php

use App\Support\LoanSchedule;
use App\Support\Money;
use Carbon\CarbonImmutable;

function loanRows(string $principal, int $count, ?string $amount, ?string $rate = null, int $every = 1, string $first = '2027-01-05', string $from = '2026-12-05'): array
{
    return LoanSchedule::build($principal, $count, $amount, $every, CarbonImmutable::parse($first), $rate, CarbonImmutable::parse($from));
}

it('takes the interest of what is left when there is a rate', function () {
    $rows = loanRows('100000', 12, '8884.88', '12');

    expect($rows)->toHaveCount(12)
        ->and($rows[0])->toBe(['number' => 1, 'due_date' => '2027-01-05', 'amount' => '8884.88', 'principal' => '7884.88', 'interest' => '1000.00'])
        ->and($rows[1]['interest'])->toBe('921.15')
        ->and(Money::sum(array_column($rows, 'principal')))->toBe('100000.00')
        ->and(loanRows('100000', 4, '26902.71', '12', 3)[0]['interest'])->toBe('3000.00');
});

it('spreads the interest evenly without a rate', function () {
    $rows = loanRows('100000', 10, '11000');

    expect(array_unique(array_column($rows, 'interest')))->toBe(['1000.00'])->and(array_unique(array_column($rows, 'principal')))->toBe(['10000.00']);
});

it('clears the loan with the last row', function () {
    expect(array_column(loanRows('10000', 3, '3333'), 'amount'))->toBe(['3333.00', '3333.00', '3334.00'])
        ->and(array_column(loanRows('1000', 5, '600', '12'), 'amount'))->toBe(['600.00', '414.10']);
});

it('has everything due on one day for a one-time repayment', function () {
    expect(loanRows('50000', 1, null)[0])->toMatchArray(['amount' => '50000.00', 'interest' => '0.00'])
        ->and(loanRows('50000', 1, null, '12', first: '2027-03-05')[0])->toMatchArray(['amount' => '51500.00', 'interest' => '1500.00'])
        ->and(loanRows('50000', 1, '55000', '12')[0])->toMatchArray(['principal' => '50000.00', 'interest' => '5000.00']);
});

it('counts a month from month end to month end, and part of a month by its days', function (string $from, string $due, string $interest) {
    expect(loanRows('100000', 1, null, '12', first: $due, from: $from)[0]['interest'])->toBe($interest);
})->with([
    ['2027-01-31', '2027-02-28', '1000.00'],
    ['2027-03-31', '2027-04-30', '1000.00'],
    ['2027-01-01', '2027-12-31', '11967.12'],
    ['2027-01-01', '2027-01-16', '493.15'],
    ['2027-01-05', '2027-01-05', '0.00'],
]);

it('refuses installments that are too small', function (array $plan) {
    expect(loanRows(...$plan))->toBe([]);
})->with([
    'only the interest' => [['100000', 12, '1000', '12']],
    'less than the loan' => [['100000', 10, '9000']],
    'one-time, less than the loan' => [['100000', 1, '99999', '12']],
]);

it('keeps the day of the month, or the last day of a short month', function () {
    expect(array_column(loanRows('300', 3, '100', first: '2027-01-31'), 'due_date'))->toBe(['2027-01-31', '2027-02-28', '2027-03-31'])
        ->and(array_column(loanRows('300', 3, '100', every: 6, first: '2027-08-31'), 'due_date'))->toBe(['2027-08-31', '2028-02-29', '2028-08-31']);
});

it('suggests interest for what is due and the next row, and only principal beyond', function (string $amount, string $day, array $parts, string $covered = '0') {
    $rows = array_map(fn (array $row, int $index): array => [...$row, 'covered' => $index === 0 ? Money::add($covered, '0') : '0.00'], $plan = loanRows('100000', 10, '11000'), array_keys($plan));

    expect(LoanSchedule::suggest($rows, $amount, CarbonImmutable::parse($day), '100000'))->toBe(['principal' => $parts[0], 'interest' => $parts[1]]);
})->with([
    'one installment' => ['11000', '2026-12-20', ['10000.00', '1000.00']],
    'less than the interest' => ['500', '2026-12-20', ['0.00', '500.00']],
    'the rest of a part paid one' => ['10500', '2026-12-20', ['10000.00', '500.00'], '500'],
    'two at once, one of them early' => ['22000', '2026-12-20', ['21000.00', '1000.00']],
    'late ones and the next' => ['33000', '2027-02-10', ['30000.00', '3000.00']],
    'on the due day' => ['11000', '2027-01-05', ['10000.00', '1000.00']],
    'more than is owed, the rest is not called interest' => ['104000', '2026-12-20', ['100000.00', '1000.00']],
]);
