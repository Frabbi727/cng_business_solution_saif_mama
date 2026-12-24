<?php

use App\Services\AccountsChecker;

beforeEach(fn () => prepareContractSteps($this));

afterEach(fn () => expect(app(AccountsChecker::class)->run())->toBe([]));

it('makes a corrected entry equal to one entered right', function (string $step, array $wrong, string $end) {
    expectCorrectedLikeRight($this, $step, $wrong, $end);
})->with([
    'payment amount' => ['payment', ['amount' => '2750']],
    'payment date' => ['payment', ['date' => '2026-12-17']],
    'payment account' => ['payment', ['lines' => 'bank']],
    'later payment' => ['second', ['amount' => '21000.55']],
    'maf' => ['waiver', ['amount' => '35000']],
    'late fee' => ['fee', ['amount' => '5000']],
    'late fee day' => ['fee', ['due_date' => '2027-06-25']],
    'new dates' => ['dates', ['months' => '3', 'first_due_date' => '2027-03-01']],
])->with(['settle', 'return']);
