<?php

use App\Actions\Cng\CorrectContract;
use App\Actions\Cng\CorrectContractAdjustment;
use App\Actions\Cng\CorrectContractReturn;
use App\Actions\Cng\CorrectPurchase;
use App\Actions\Customers\CorrectCustomerPayment;
use App\Enums\ContractStatus;
use App\Models\CustomerPayment;
use App\Models\Purchase;
use App\Services\AccountsChecker;
use App\Services\ContractCalculator;
use Illuminate\Validation\ValidationException;

beforeEach(fn () => prepareContractSteps($this));

afterEach(fn () => expect(app(AccountsChecker::class)->run())->toBe([]));

it('makes a corrected end equal to one entered right', function (string $step, array $wrong) {
    $right = [...$this->steps, $step === 'settle' ? 'return' : 'settle' => null];
    $clean = pictureOf($right);
    $saved = enterSteps([...$right, $step => [...$right[$step], ...$wrong]]);
    expect(wholePicture())->not->toBe($clean);

    correctDocument(correctionOf($step), $saved[$step], $right[$step]);
    expect(wholePicture())->toBe($clean);
})->with([
    'received' => ['settle', ['received' => '210000']],
    'received nothing' => ['settle', ['received' => '0']],
    'settle date' => ['settle', ['date' => '2026-12-19']],
    'value' => ['return', ['agreed_value' => '200000']],
    'refund' => ['return', ['refund' => '0']],
    'return date' => ['return', ['date' => '2026-12-19']],
]);

it('takes the payment away when a settlement turns out to have received nothing', function () {
    $right = [...$this->steps, 'return' => null, 'settle' => [...$this->steps['settle'], 'received' => '0']];
    $clean = pictureOf($right);
    $saved = enterSteps([...$this->steps, 'return' => null]);
    correctDocument(CorrectContractAdjustment::class, $saved['settle'], $right['settle']);
    expect(wholePicture())->toBe($clean);
});

it('makes a deleted entry disappear without a trace in the figures', function (string $step, string $end) {
    $all = [...$this->steps, $end === 'settle' ? 'return' : 'settle' => null];
    $clean = pictureOf([...$all, $step => null]);
    $saved = enterSteps($all);
    correctDocument(correctionOf($step), $saved[$step], null);
    expect(wholePicture())->toBe($clean);
})->with(['payment', 'waiver', 'fee', 'dates', 'second'])->with(['settle', 'return']);

it('deletes the end of a contract', function (string $end) {
    $clean = pictureOf([...$this->steps, 'settle' => null, 'return' => null]);
    $saved = enterSteps([...$this->steps, $end === 'settle' ? 'return' : 'settle' => null]);
    correctDocument(correctionOf($end), $saved[$end], null);
    expect(wholePicture())->toBe($clean)->and($saved['sale']->fresh()->status)->toBe(ContractStatus::Active);
})->with(['settle', 'return']);

it('deletes a sale with everything on it', function (string $end) {
    $clean = wholePicture();
    $saved = enterSteps([...$this->steps, $end === 'settle' ? 'return' : 'settle' => null]);
    correctDocument(CorrectContract::class, $saved['sale'], null);

    expect(wholePicture())->toBe($clean)->and($saved['sale']->fresh()->status)->toBe(ContractStatus::Cancelled)
        ->and($saved['payment']->fresh()->cancel_reason)->toBe('ভুল');
    expect(sellCng($this->units[0]->fresh())->contract_no)->toBe('K-00002');
})->with(['settle', 'return']);

it('opens a closed contract again and keeps its numbers', function () {
    $saved = enterSteps([...$this->steps, 'settle' => null, 'return' => null]);
    $last = receiveKisti($saved['sale'], app(ContractCalculator::class)->due($saved['sale']));
    expect($saved['sale']->fresh()->status)->toBe(ContractStatus::Closed);

    correctDocument(CorrectCustomerPayment::class, $last, ['date' => '2026-12-20', 'amount' => '1000', 'lines' => cashLine(), 'note' => '']);
    expect($saved['sale']->fresh())->status->toBe(ContractStatus::Active)->closed_at->toBeNull()->contract_no->toBe('K-00001')
        ->and($last->fresh()->receipt_no)->toBe('R-00003');
});

it('refuses payments above the new baki, and names the payment', function () {
    $contract = enterSteps(['sale' => $this->steps['sale']])['sale'];
    receiveKisti($contract, '300000');
    expect(fn () => correctDocument(CorrectContract::class, $contract, [...$this->steps['sale'], 'sale_price' => '400000']))->toThrow(ValidationException::class, 'R-00001');
});

it('refuses to undo a return when the CNG was sold again', function () {
    $saved = enterSteps([...$this->steps, 'settle' => null]);
    $again = sellCng($this->units[0]->fresh());
    expect(fn () => correctDocument(CorrectContractReturn::class, $saved['return'], null))->toThrow(ValidationException::class, $again->contract_no);

    correctDocument(CorrectContractReturn::class, $saved['return'], [...$this->steps['return'], 'agreed_value' => '320000']);
    expect($again->fresh()->unit_cost)->toBe('320000.00');
});

it('carries a corrected purchase into every sale of the CNG', function () {
    $saved = enterSteps([...$this->steps, 'settle' => null]);
    $again = sellCng($this->units[0]->fresh());
    $purchase = Purchase::query()->with('units')->orderBy('id')->firstOrFail();
    $row = cngRow(['price' => '460000', 'id' => (string) $this->units[0]->id, 'chassis_no' => $this->units[0]->chassis_no, 'engine_no' => $this->units[0]->engine_no]);
    correctDocument(CorrectPurchase::class, $purchase, [...purchaseForm([$row], ['date' => '2026-12-05']), 'supplier_id' => (string) $purchase->supplier_id]);
    expect($saved['sale']->fresh()->unit_cost)->toBe('460000.00')->and($again->fresh()->unit_cost)->toBe('300000.00');
});

it('refuses to delete a purchase when its CNG was sold and came back', function () {
    enterSteps([...$this->steps, 'settle' => null]);
    expect(fn () => correctDocument(CorrectPurchase::class, Purchase::query()->orderBy('id')->firstOrFail(), null))->toThrow(ValidationException::class);
});

it('refuses a payment of a settlement on its own', function () {
    enterSteps([...$this->steps, 'return' => null]);
    expect(fn () => correctDocument(CorrectCustomerPayment::class, CustomerPayment::whereNotNull('settlement_id')->sole(), null))->toThrow(ValidationException::class);
});
