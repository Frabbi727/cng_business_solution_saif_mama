<?php

use App\Actions\Cng\ChargeLateFee;
use App\Actions\Cng\RescheduleContract;
use App\Actions\Cng\SettleContract;
use App\Actions\Cng\WaiveAmount;
use App\Enums\AccountCode;
use App\Enums\ContractStatus;
use App\Livewire\Cng\ContractPage;
use App\Models\ActivityLog;
use App\Models\ContractAdjustment;
use App\Models\CustomerPayment;
use App\Models\MoneyAccount;
use App\Models\User;
use App\Services\AccountsChecker;
use App\Services\ContractCalculator;
use App\Services\LedgerService;
use App\Support\Money;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-20 11:00', 'Asia/Dhaka'));
    $this->actingAs(User::factory()->owner()->create());
    $this->cash = MoneyAccount::query()->orderBy('id')->firstOrFail();
    $this->contract = goldenSale();
    $this->calculator = app(ContractCalculator::class);
});

afterEach(fn () => expect(app(AccountsChecker::class)->run())->toBe([]));

it('settles the golden contract with 20,000 maf (golden step 5)', function () {
    receiveKisti($this->contract, '27500');
    $before = $this->cash->balance();
    changeContract(SettleContract::class, $this->contract, ['received' => '282500']);

    expect($this->contract->fresh()->status)->toBe(ContractStatus::Closed)->and($this->calculator->due($this->contract))->toBe('0.00')
        ->and(Money::sub($this->cash->balance(), $before))->toBe('282500.00')
        ->and(balanceOf(AccountCode::InterestIncome))->toBe('10000.00')->and(balanceOf(AccountCode::SettlementLoss))->toBe('0.00')->and(balanceOf(AccountCode::UnearnedInterest))->toBe('0.00');
});

it('takes a maf from the interest first, and the rest is a loss', function (string $received, string $maf, string $interest, string $loss) {
    receiveKisti($this->contract, '10000');
    changeContract(SettleContract::class, $this->contract, ['received' => $received]);
    $waiver = ContractAdjustment::sole();

    expect($waiver)->amount->toBe($maf)->loss_part->toBe($loss)->and(balanceOf(AccountCode::InterestIncome))->toBe($interest)->and(balanceOf(AccountCode::SettlementLoss))->toBe($loss);
    expect(CustomerPayment::whereNotNull('settlement_id')->pluck('settlement_id')->all())->toBe($received === '0' ? [] : [$waiver->settlement_id]);
})->with([['300000', '20000.00', '10000.00', '0.00'], ['280000', '40000.00', '909.09', '10909.09'], ['0', '320000.00', '909.09', '290909.09']]);

it('shows what a settlement gives up before saving', function () {
    $page = Livewire::test(ContractPage::class, ['contract' => $this->contract])->call('start', 'settle')->set('form.received', '290000')
        ->assertSee('৳40,000')->assertSee('৳10,000')->set('form.reason', 'Shesh')->call('save');
    expect($page->get('confirmMessage'))->toContain('৳40,000');
    $page->confirmNow()->assertHasNoErrors();
    expect($this->contract->fresh()->status)->toBe(ContractStatus::Closed)->and(ActivityLog::latest('id')->first()->reason)->toBe('Shesh');
});

it('gives a maf on an open contract', function () {
    changeContract(WaiveAmount::class, $this->contract, ['amount' => '5000']);
    expect($this->calculator->due($this->contract))->toBe('325000.00')->and($this->calculator->interestRemaining($this->contract))->toBe('25000.00')
        ->and($this->calculator->schedule($this->contract)[0]['covered'])->toBe('5000.00')->and($this->contract->fresh()->status)->toBe(ContractStatus::Active);
});

it('adds a late fee with its own kisti', function () {
    changeContract(ChargeLateFee::class, $this->contract, ['amount' => '500', 'due_date' => '2027-01-25']);
    $rows = $this->calculator->schedule($this->contract);

    expect($this->calculator->due($this->contract))->toBe('330500.00')->and($rows)->toHaveCount(13)
        ->and($rows[1])->due_date->toBe('2027-01-25')->amount->toBe('500.00')->number->toBe(2)->and(balanceOf(AccountCode::OtherIncome))->toBe('500.00');
    receiveKisti($this->contract, '330500');
    expect($this->contract->fresh()->status)->toBe(ContractStatus::Closed)->and(balanceOf(AccountCode::UnearnedInterest))->toBe('0.00');
});

it('makes new kisti for what is owed now', function () {
    receiveKisti($this->contract, '30000');
    changeContract(RescheduleContract::class, $this->contract, ['months' => '7', 'first_due_date' => '2027-03-31']);
    $rows = $this->calculator->schedule($this->contract);

    expect($rows)->toHaveCount(7)->and(Money::sum(array_column($rows, 'amount')))->toBe('300000.00')->and($rows[0])->due_date->toBe('2027-03-31')->covered->toBe('0.00')
        ->and($rows[1]['due_date'])->toBe('2027-04-30')->and($rows[2]['due_date'])->toBe('2027-05-31');
    receiveKisti($this->contract, '1000');
    expect($this->calculator->schedule($this->contract)[0]['covered'])->toBe('1000.00');
});

it('refuses wrong changes', function (string $change, array $data) {
    receiveKisti($this->contract, '1000');
    expect(fn () => changeContract($change, $this->contract, $data))->toThrow(ValidationException::class);
})->with([
    'maf above the baki' => [WaiveAmount::class, ['amount' => '329000.01']],
    'maf of nothing' => [WaiveAmount::class, ['amount' => '0']],
    'no reason' => [WaiveAmount::class, ['amount' => '5', 'reason' => ' ']],
    'before the sale' => [WaiveAmount::class, ['amount' => '5', 'date' => '2026-12-19']],
    'settling with everything' => [SettleContract::class, ['received' => '329000']],
    'settling with more' => [SettleContract::class, ['received' => '329001']],
    'a fee due before its date' => [ChargeLateFee::class, ['amount' => '5', 'due_date' => '2026-12-19']],
    'no months' => [RescheduleContract::class, ['months' => '0', 'first_due_date' => '2027-01-01']],
    'new kisti in the past' => [RescheduleContract::class, ['months' => '3', 'first_due_date' => '2026-12-19']],
]);

it('refuses changes on a closed contract', function (string $change, array $data) {
    receiveKisti($this->contract, '330000');
    expect(fn () => changeContract($change, $this->contract, $data))->toThrow(ValidationException::class);
})->with([[WaiveAmount::class, ['amount' => '1']], [ChargeLateFee::class, ['amount' => '1', 'due_date' => '2027-01-01']], [RescheduleContract::class, ['months' => '3', 'first_due_date' => '2027-01-01']], [SettleContract::class, ['received' => '0']]]);

it('keeps the baki of the customer equal to the contracts', function () {
    changeContract(ChargeLateFee::class, $this->contract, ['amount' => '500', 'due_date' => '2027-01-25']);
    changeContract(WaiveAmount::class, $this->contract, ['amount' => '100']);
    expect(app(LedgerService::class)->customerBalance($this->contract->customer))->toBe($this->calculator->due($this->contract));
});

it('is only for the owner', function () {
    $this->actingAs(User::factory()->create());
    expect(fn () => changeContract(WaiveAmount::class, $this->contract, ['amount' => '1']))->toThrow(AuthorizationException::class);
    Livewire::test(ContractPage::class, ['contract' => $this->contract])->assertDontSee(__('cng.settle'))->call('start', 'waive')->assertForbidden();
});
