<?php

use App\Enums\KistiState;
use App\Support\KistiSchedule;
use App\Support\Money;
use Carbon\CarbonImmutable;

it('divides the due into whole taka and gives the last kisti the rest', function (string $due, int $months, array $amounts) {
    $rows = KistiSchedule::build($due, $months, CarbonImmutable::parse('2026-01-10'));
    expect(array_column($rows, 'amount'))->toBe($amounts)->and(Money::sum(array_column($rows, 'amount')))->toBe(Money::add($due, '0'));
})->with([
    'golden' => ['330000', 12, array_fill(0, 12, '27500.00')],
    'rounded' => ['100000', 3, ['33333.00', '33333.00', '33334.00']],
    'paisa' => ['100.50', 2, ['50.00', '50.50']],
    'fewer taka than months' => ['5', 12, array_fill(0, 5, '1.00')],
    'less than one taka' => ['0.40', 12, ['0.40']],
    'nothing' => ['0', 12, []],
]);

it('keeps the day of the month, or the last day of a short month', function () {
    expect(array_column(KistiSchedule::build('300', 3, CarbonImmutable::parse('2027-01-31')), 'due_date'))->toBe(['2027-01-31', '2027-02-28', '2027-03-31'])
        ->and(array_column(KistiSchedule::build('300', 3, CarbonImmutable::parse('2027-01-31')), 'number'))->toBe([1, 2, 3]);
});

it('covers the oldest kisti first', function () {
    $rows = KistiSchedule::build('400', 4, CarbonImmutable::parse('2026-10-25'));
    $covered = KistiSchedule::cover($rows, '150', CarbonImmutable::parse('2026-12-25'));

    expect(array_column($covered, 'covered'))->toBe(['100.00', '50.00', '0.00', '0.00'])
        ->and(array_column($covered, 'state'))->toBe([KistiState::Paid, KistiState::Overdue, KistiState::Due, KistiState::Due]);
});

it('calls a kisti overdue only from the day after', function (string $today, KistiState $state) {
    $rows = KistiSchedule::build('100', 1, CarbonImmutable::parse('2026-12-25'));
    expect(KistiSchedule::cover($rows, '40', CarbonImmutable::parse($today))[0]['state'])->toBe($state);
})->with([['2026-12-25', KistiState::Part], ['2026-12-26', KistiState::Overdue]]);
