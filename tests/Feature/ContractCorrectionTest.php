<?php

use App\Services\AccountsChecker;

beforeEach(fn () => prepareContractSteps($this));

afterEach(fn () => expect(app(AccountsChecker::class)->run())->toBe([]));

it('makes a corrected sale equal to one entered right', function (string $step, array $wrong, string $end) {
    expectCorrectedLikeRight($this, $step, $wrong, $end);
})->with([
    'price' => ['sale', ['sale_price' => '510000']],
    'discount' => ['sale', ['discount_type' => 'flat', 'discount_value' => '7000']],
    'down payment' => ['sale', ['down_payment' => '190000']],
    'down payment account' => ['sale', ['lines' => 'bank']],
    'interest' => ['sale', ['interest_total' => '45000']],
    'no interest' => ['sale', ['interest_total' => '0']],
    'months' => ['sale', ['months' => '24']],
    'first kisti' => ['sale', ['first_due_date' => '2027-02-10']],
    'customer' => ['sale', ['customer_id' => 'other']],
    'unit' => ['sale', ['cng_unit_id' => 'other']],
    'sale date' => ['sale', ['date' => '2026-12-08']],
])->with(['settle', 'return']);
