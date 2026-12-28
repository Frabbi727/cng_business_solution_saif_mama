<?php

use App\Actions\Customers\ReceivePayment;
use App\Enums\AccountCode;
use App\Enums\ContractStatus;
use App\Enums\KistiState;
use App\Livewire\Money\ReceivePage;
use App\Models\Customer;
use App\Models\CustomerPayment;
use App\Models\MoneyAccount;
use App\Models\Operation;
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
    $this->owner = User::factory()->owner()->create();
    $this->actingAs($this->owner);
    $this->cash = MoneyAccount::query()->orderBy('id')->firstOrFail();
    $this->contract = goldenSale();
    $this->calculator = app(ContractCalculator::class);
});

afterEach(fn () => expect(app(AccountsChecker::class)->run())->toBe([]));

it('receives a kisti (golden step 4)', function () {
    $before = $this->cash->balance();
    $payment = receiveKisti($this->contract, '27500');

    expect($payment)->receipt_no->toBe('R-00001')->interest_part->toBe('2500.00')
        ->and($this->calculator->due($this->contract))->toBe('302500.00')->and($this->calculator->interestRemaining($this->contract))->toBe('27500.00')
        ->and(Money::sub($this->cash->balance(), $before))->toBe('27500.00')->and(balanceOf(AccountCode::InterestIncome))->toBe('2500.00')
        ->and($this->calculator->schedule($this->contract)[0]['state'])->toBe(KistiState::Paid);
});

it('covers the oldest kisti first when less or more is paid', function () {
    receiveKisti($this->contract, '20000');
    expect($this->calculator->schedule($this->contract)[0])->covered->toBe('20000.00')->state->toBe(KistiState::Part);
    receiveKisti($this->contract, '50000');
    expect(array_column($this->calculator->schedule($this->contract), 'covered'))->toBe(['27500.00', '27500.00', '15000.00', ...array_fill(0, 9, '0.00')]);
});

it('refuses more than the baki, nothing, or a day before the sale', function (string $amount, string $date) {
    expect(fn () => receiveKisti($this->contract, $amount, ['date' => $date]))->toThrow(ValidationException::class)->and(CustomerPayment::count())->toBe(0);
})->with([['330000.01', '2026-12-20'], ['0', '2026-12-20'], ['x', '2026-12-20'], ['100', '2026-12-19'], ['100', '2026-12-21']]);

it('closes the contract when the baki is cleared', function () {
    receiveKisti($this->contract, '330000');
    expect($this->contract->fresh())->status->toBe(ContractStatus::Closed)->and($this->contract->fresh()->closed_at->toDateString())->toBe('2026-12-20')
        ->and($this->calculator->interestRemaining($this->contract))->toBe('0.00')->and(balanceOf(AccountCode::UnearnedInterest))->toBe('0.00');
    expect(fn () => receiveKisti($this->contract, '1'))->toThrow(ValidationException::class);
});

it('takes money for two contracts in one tap, from two accounts', function () {
    $bkash = addMoneyAccount();
    $second = sellCng(buyCng([cngRow()])->units->sole(), ['customer_id' => (string) $this->contract->customer_id, 'sale_price' => '2000', 'down_payment' => '0', 'interest_total' => '0']);
    $before = $this->cash->balance();
    $operation = app(ReceivePayment::class)->handle((string) Str::uuid(), $this->contract->customer_id, '2026-12-20', [$this->contract->id => '27500', $second->id => '500'], [
        ['money_account_id' => $this->cash->id, 'amount' => '20000'], ['money_account_id' => $bkash->id, 'amount' => '8000'],
    ]);
    $payments = CustomerPayment::query()->with('paymentLines')->orderBy('id')->get();

    expect($payments->pluck('receipt_no')->all())->toBe(['R-00001', 'R-00002'])->and($payments->pluck('operation_id')->unique()->all())->toBe([$operation->id])
        ->and($payments[0]->paymentLines->pluck('amount')->all())->toBe(['20000.00', '7500.00'])->and($payments[1]->paymentLines->pluck('amount')->all())->toBe(['500.00'])
        ->and(Money::sub($this->cash->balance(), $before))->toBe('20000.00')->and($bkash->balance())->toBe('8000.00');
});

it('refuses a contract of someone else', function () {
    $other = sellCng(buyCng([cngRow()])->units->sole(), ['sale_price' => '2000', 'down_payment' => '0']);
    expect(fn () => app(ReceivePayment::class)->handle((string) Str::uuid(), $this->contract->customer_id, '2026-12-20', [$other->id => '5'], [['money_account_id' => $this->cash->id, 'amount' => '']]))->toThrow(ValidationException::class);
});

it('suggests what is overdue, oldest contract first', function () {
    $second = sellCng(buyCng([cngRow()])->units->sole(), ['customer_id' => (string) $this->contract->customer_id, 'sale_price' => '1200', 'down_payment' => '0', 'interest_total' => '0', 'first_due_date' => '2026-12-31']);
    receiveKisti($this->contract, '1000');
    $this->travelTo(CarbonImmutable::parse('2027-02-20 11:00', 'Asia/Dhaka'));

    Livewire::test(ReceivePage::class)->set('customerSearch', $this->contract->customer->phone)->call('chooseCustomer', $this->contract->customer_id)
        ->assertSeeInOrder(['K-00001', 'K-00002'])->assertSet("form.amounts.{$this->contract->id}", '54000.00')->assertSet("form.amounts.{$second->id}", '200.00')
        ->call('save')->confirmNow()->assertHasNoErrors();
    expect(Money::sum(CustomerPayment::pluck('amount')))->toBe('55200.00');
});

it('lists who owes, and opens a payment on its bill', function () {
    $customer = $this->contract->customer;
    Livewire::test(ReceivePage::class)->assertSee($customer->name)->assertSeeHtml("chooseCustomer({$customer->id})")->assertDontSee(__('people.nobody_owes'));
    receiveKisti($this->contract, '1000');
    Livewire::test(ReceivePage::class)->assertSeeHtml('href="'.route('cng.contracts.show', $this->contract).'"');

    $free = Customer::factory()->create();
    Livewire::test(ReceivePage::class)->assertDontSeeHtml("chooseCustomer({$free->id})")
        ->set('customerSearch', $free->phone)->assertSeeHtml("chooseCustomer({$free->id})")->assertDontSeeHtml("chooseCustomer({$customer->id})");
});

it('lets a salesman receive today only', function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-21 11:00', 'Asia/Dhaka'));
    $this->actingAs(User::factory()->create());
    $this->get(route('money.receive'))->assertOk();
    expect(fn () => receiveKisti($this->contract, '5', ['date' => '2026-12-20']))->toThrow(ValidationException::class);
    expect(receiveKisti($this->contract, '5', ['date' => '2026-12-21'])->amount)->toBe('5.00');
});

it('saves a double tap once', function () {
    $id = (string) Str::uuid();
    foreach ([1, 2] as $tap) {
        app(ReceivePayment::class)->handle($id, $this->contract->customer_id, '2026-12-20', [$this->contract->id => '200000'], [['money_account_id' => $this->cash->id, 'amount' => '']]);
    }
    expect(CustomerPayment::count())->toBe(1)->and(Operation::where('request_id', $id)->count())->toBe(1);
});

it('always ends with no interest left, whatever the amounts', function () {
    mt_srand(7);
    while (Money::compare($due = $this->calculator->due($this->contract), '0') > 0) {
        $odd = mt_rand(1, 60000).'.'.str_pad((string) mt_rand(0, 99), 2, '0', STR_PAD_LEFT);
        receiveKisti($this->contract, Money::compare($odd, $due) > 0 ? $due : $odd);
    }
    expect(balanceOf(AccountCode::UnearnedInterest))->toBe('0.00')->and(balanceOf(AccountCode::InterestIncome))->toBe('30000.00')
        ->and(Money::sum(CustomerPayment::pluck('interest_part')))->toBe('30000.00');
});
