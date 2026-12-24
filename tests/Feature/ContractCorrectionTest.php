<?php

use App\Services\AccountsChecker;

beforeEach(fn () => prepareContractSteps($this));

afterEach(fn () => expect(app(AccountsChecker::class)->run())->toBe([]));

it('makes a corrected entry equal to one entered right', function (string $step, array $wrong, string $end) {
    $right = [...$this->steps, $end === 'settle' ? 'return' : 'settle' => null];
    $clean = pictureOf($right);
    $lines = fn (array $data): array => array_map(fn (mixed $value): mixed => $value === 'bank' ? [['money_account_id' => $this->bank->id, 'amount' => '']] : $value, $data);
    $wrong = match (true) {
        isset($wrong['customer_id']) => ['customer_id' => (string) $this->customers[1]->id],
        isset($wrong['cng_unit_id']) => ['cng_unit_id' => (string) $this->units[1]->id],
        default => $lines($wrong),
    };
    $saved = enterSteps([...$right, $step => [...$right[$step], ...$wrong]]);
    expect(wholePicture())->not->toBe($clean);

    correctDocument(correctionOf($step), $saved[$step], $right[$step]);
    expect(wholePicture())->toBe($clean);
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
    'payment amount' => ['payment', ['amount' => '2750']],
    'payment date' => ['payment', ['date' => '2026-12-17']],
    'payment account' => ['payment', ['lines' => 'bank']],
    'later payment' => ['second', ['amount' => '21000.55']],
    'maf' => ['waiver', ['amount' => '35000']],
    'late fee' => ['fee', ['amount' => '5000']],
    'late fee day' => ['fee', ['due_date' => '2027-06-25']],
    'new dates' => ['dates', ['months' => '3', 'first_due_date' => '2027-03-01']],
])->with(['settle', 'return']);
