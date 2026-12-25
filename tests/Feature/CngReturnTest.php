<?php

use App\Actions\Cng\AddUnitCost;
use App\Actions\Cng\ReturnCng;
use App\Enums\AccountCode;
use App\Enums\ContractStatus;
use App\Enums\UnitStatus;
use App\Exceptions\BelowZeroException;
use App\Livewire\Cng\ContractPage;
use App\Models\ContractReturn;
use App\Models\MoneyAccount;
use App\Models\User;
use App\Services\AccountsChecker;
use App\Services\ContractCalculator;
use App\Support\Money;
use Carbon\CarbonImmutable;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-20 11:00', 'Asia/Dhaka'));
    $this->actingAs(User::factory()->owner()->create());
    $this->cash = MoneyAccount::query()->orderBy('id')->firstOrFail();
    $this->contract = goldenSale();
    receiveKisti($this->contract, '27500');
});

afterEach(fn () => expect(app(AccountsChecker::class)->run())->toBe([]));

it('takes a CNG back with a loss', function () {
    $return = changeContract(ReturnCng::class, $this->contract, ['agreed_value' => '250000']);

    expect($return)->due_before->toBe('302500.00')->interest_before->toBe('27500.00')
        ->and($this->contract->fresh()->status)->toBe(ContractStatus::Returned)->and(app(ContractCalculator::class)->due($this->contract))->toBe('0.00')
        ->and($this->contract->unit->fresh())->status->toBe(UnitStatus::InStock)->total_cost->toBe('250000.00')
        ->and(balanceOf(AccountCode::SettlementLoss))->toBe('25000.00')->and(balanceOf(AccountCode::CngStock))->toBe('250000.00')->and(balanceOf(AccountCode::CustomerBaki))->toBe('0.00');
});

it('counts a higher value as income', function () {
    changeContract(ReturnCng::class, $this->contract, ['agreed_value' => '280000']);
    expect(balanceOf(AccountCode::OtherIncome))->toBe('5000.00')->and(balanceOf(AccountCode::SettlementLoss))->toBe('0.00');
});

it('gives money back from the chosen account', function () {
    $bank = addMoneyAccount('City Bank', 'bank');
    recordMoney('owner_in', '50000', ['date' => '2026-12-20', 'money_account_id' => $bank->id]);
    changeContract(ReturnCng::class, $this->contract, ['agreed_value' => '300000', 'refund' => '40000', 'lines' => [['money_account_id' => $bank->id, 'amount' => '']]]);
    expect($bank->balance())->toBe('10000.00')->and(balanceOf(AccountCode::SettlementLoss))->toBe('15000.00');
});

it('asks before the refund leaves an account below zero', function () {
    $bank = addMoneyAccount('City Bank', 'bank');
    $data = ['agreed_value' => '300000', 'refund' => '40000', 'lines' => [['money_account_id' => $bank->id, 'amount' => '']]];
    expect(fn () => changeContract(ReturnCng::class, $this->contract, $data, false))->toThrow(BelowZeroException::class);

    Livewire::test(ContractPage::class, ['contract' => $this->contract])->call('start', 'return')->set('form.agreed_value', '300000')->set('form.refund', '40000')
        ->set('form.lines.0.money_account_id', (string) $bank->id)->set('form.reason', 'Ferot')->call('save')->confirmNow()->confirmNow()->assertHasNoErrors();
    expect(ContractReturn::count())->toBe(1);
});

it('can be sold again with the right profit, after more costs', function () {
    changeContract(ReturnCng::class, $this->contract, ['agreed_value' => '250000']);
    app(AddUnitCost::class)->handle((string) Str::uuid(), $this->contract->cng_unit_id, ['type' => 'other', 'name' => 'Repair', 'amount' => '5000', 'date' => '2026-12-20', 'lines' => [['money_account_id' => $this->cash->id, 'amount' => '']]]);
    $again = sellCng($this->contract->unit->fresh(), ['sale_price' => '300000', 'down_payment' => '300000']);

    expect($again->unit_cost)->toBe('255000.00')->and($this->contract->fresh()->unit_cost)->toBe('450000.00')->and($this->contract->unit->fresh()->status)->toBe(UnitStatus::Sold);
});

it('takes back a CNG that was fully paid', function () {
    receiveKisti($this->contract, '302500');
    $before = $this->cash->balance();
    changeContract(ReturnCng::class, $this->contract, ['agreed_value' => '400000', 'refund' => '400000']);
    expect(Money::sub($before, $this->cash->balance()))->toBe('400000.00')->and(balanceOf(AccountCode::SettlementLoss))->toBe('0.00')->and($this->contract->fresh()->status)->toBe(ContractStatus::Returned);
});

it('is the last thing on a contract', function () {
    changeContract(ReturnCng::class, $this->contract, ['agreed_value' => '250000']);
    expect(fn () => receiveKisti($this->contract, '1'))->toThrow(ValidationException::class)
        ->and(fn () => changeContract(ReturnCng::class, $this->contract, ['agreed_value' => '1']))->toThrow(ValidationException::class);
});
