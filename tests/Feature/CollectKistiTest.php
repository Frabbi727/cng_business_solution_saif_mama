<?php

use App\Actions\Cng\RescheduleContract;
use App\Enums\AccountCode;
use App\Enums\ContractStatus;
use App\Enums\Report;
use App\Livewire\Cng\ContractPage;
use App\Livewire\Money\ReceivePage;
use App\Models\Contract;
use App\Models\CustomerPayment;
use App\Models\MoneyAccount;
use App\Models\User;
use App\Services\AccountsChecker;
use App\Services\ContractCalculator;
use App\Services\KistiHistory;
use App\Services\ReportTables;
use App\Support\Money;
use Carbon\CarbonImmutable;
use Livewire\Livewire;

// The contract: 12 kisti of 27,500 from 10/01/2027, today is 20/12/2026.
beforeEach(function () {
    prepareContractSteps($this);
    $this->contract = enterSteps(['sale' => $this->steps['sale']])['sale']->fresh();
    $this->open = fn () => Livewire::test(ContractPage::class, ['contract' => $this->contract]);
    $this->history = fn (): array => app(KistiHistory::class)->of(Contract::query()->whereKey($this->contract->id)->get())[$this->contract->id];
});

afterEach(fn () => expect(app(AccountsChecker::class)->run())->toBe([]));

it('collects one kisti with its button, and then shows it as collected', function () {
    $page = ($this->open)()->assertSee('wire:click="collect(1)"', false)->assertDontSee(__('cng.collected'));
    $page->call('collect', 1)->assertSet("form.amounts.{$this->contract->id}", '27500.00')
        ->call('saveCollection')->assertHasNoErrors()->assertSee(__('people.check_collection'))->assertSee(Money::format('302500'));
    expect(CustomerPayment::count())->toBe(0);

    $page->confirmNow()->assertHasNoErrors()->assertSet('isCollecting', false)->assertSee(__('cng.collected'))
        ->assertDontSee('wire:click="collect(1)"', false)->assertSee('wire:click="collect(2)"', false)->assertSee(__('people.print_receipt'));
    expect(CustomerPayment::sole()->amount)->toBe('27500.00');
});

it('collects several kisti early from the button of a later one, or with a quick choice', function () {
    $page = ($this->open)()->call('collect', 3)->assertSet("form.amounts.{$this->contract->id}", '82500.00')
        ->call('fillKisti', $this->contract->id, 2)->assertSet("form.amounts.{$this->contract->id}", '55000.00')
        ->call('saveCollection')->confirmNow()->assertHasNoErrors();

    expect(array_column(array_slice(($this->history)()['rows'], 0, 3), 'covered'))->toBe(['27500.00', '27500.00', '0.00'])
        ->and(app(ContractCalculator::class)->overview())->toMatchArray(['active' => 1, 'due' => '275000.00', 'ahead' => '55000.00', 'overdue' => '0.00']);
    $page->assertSee(__('cng.paid_ahead'));
});

it('keeps a kisti open when only a part was collected', function () {
    ($this->open)()->call('collect', 1)->set("form.amounts.{$this->contract->id}", '10000')->call('saveCollection')->confirmNow()->assertHasNoErrors()
        ->assertSee(__('enums.kisti_state.part'))->assertDontSee(__('cng.collected'))
        ->call('collect', 1)->assertSet("form.amounts.{$this->contract->id}", '17500.00');
});

it('refuses more than the due, and a contract that is not open', function () {
    ($this->open)()->call('collect', 1)->set("form.amounts.{$this->contract->id}", '330001')->call('saveCollection')->assertHasErrors("form.amounts.{$this->contract->id}");
    receiveKisti($this->contract, '330000');
    ($this->open)()->assertDontSee('wire:click="collect(', false);
    expect($this->contract->fresh()->status)->toBe(ContractStatus::Closed);
});

it('warns about the same payment, and still saves it when the customer really paid twice', function () {
    receiveKisti($this->contract, '27500');
    ($this->open)()->call('collect', 2)->call('saveCollection')->assertSee(CustomerPayment::sole()->receipt_no)
        ->assertSet('confirmReview.warnings', fn (array $warnings): bool => count($warnings) === 1)->confirmNow()->assertHasNoErrors();
    expect(CustomerPayment::count())->toBe(2);
});

it('stops the second of two people who collect the same kisti at once', function () {
    $first = ($this->open)()->call('collect', 1)->call('saveCollection');
    $second = Livewire::test(ReceivePage::class)->call('chooseCustomer', $this->contract->customer_id)->set("form.amounts.{$this->contract->id}", '27500')->call('save');
    $first->confirmNow()->assertHasNoErrors();
    $second->confirmNow()->assertHasErrors('item');
    expect(CustomerPayment::count())->toBe(1);

    $second->call('save')->confirmNow()->assertHasNoErrors();
    expect(CustomerPayment::count())->toBe(2);
});

it('puts money in the bank with its reference, and lets a salesman collect', function () {
    $this->actingAs(User::factory()->create());
    ($this->open)()->call('collect', 1)->set('form.lines.0.money_account_id', (string) $this->bank->id)->set('form.lines.0.note', 'TrxID 9X1')
        ->call('saveCollection')->assertSee('TrxID 9X1')->confirmNow()->assertHasNoErrors();
    expect(CustomerPayment::sole()->paymentLines->sole())->money_account_id->toBe($this->bank->id)->note->toBe('TrxID 9X1')->and($this->bank->balance())->toBe('27500.00');
});

it('tells how late a kisti was, also after several were missed', function () {
    $this->travelTo(CarbonImmutable::parse('2027-03-15 11:00', 'Asia/Dhaka'));
    expect(app(ContractCalculator::class)->overview()['overdue'])->toBe('82500.00');
    $payment = receiveKisti($this->contract, '55000');

    expect(array_column(($this->history)()['payments'][$payment->id], 'days_late', 'number'))->toBe([1 => 64, 2 => 33])
        ->and(app(ContractCalculator::class)->overview()['overdue'])->toBe('27500.00');
});

it('works with the same schedule as the contract, and keeps the one before new dates', function () {
    receiveKisti($this->contract, '27500');
    changeContract(RescheduleContract::class, $this->contract, ['date' => '2026-12-20', 'months' => '6', 'first_due_date' => '2027-02-10']);
    receiveKisti($this->contract, '1000');
    $history = ($this->history)();
    $pick = fn (array $rows): array => array_map(fn (array $row): array => [$row['number'], $row['due_date'], $row['amount'], $row['covered']], $rows);

    expect($pick($history['rows']))->toBe($pick(app(ContractCalculator::class)->schedule($this->contract)))
        ->and($history['earlier'])->toHaveCount(1)->and($history['earlier'][0]['rows'])->toHaveCount(12)->and($history['earlier'][0]['rows'][0]['covered'])->toBe('27500.00');
    ($this->open)()->assertSee(__('cng.before_new_dates', ['date' => '20/12/2026']));
});

it('reports every taka collected, by account and kind, the same as the books', function () {
    $december = [CarbonImmutable::parse('2026-12-01'), CarbonImmutable::parse('2026-12-31')];
    $down = $this->contract->down_payment;
    receiveKisti($this->contract, '55000', ['lines' => [['money_account_id' => $this->bank->id, 'amount' => '15000'], ['money_account_id' => MoneyAccount::query()->orderBy('id')->value('id'), 'amount' => '40000']]]);
    $table = app(ReportTables::class)->make(Report::KistiCollection, ...$december);

    expect($table->totals)->toBe(['down' => $down, 'kisti' => '0.00', 'ahead' => '55000.00', 'total' => Money::add($down, '55000')])
        ->and($table->groupTotal('City Bank', 'total'))->toBe($this->bank->balance());

    $status = app(ReportTables::class)->make(Report::KistiContracts, ...$december);
    expect($status->totals['baki'])->toBe(balanceOf(AccountCode::CustomerBaki))
        ->and(Money::sub($status->totals['contract_value'], Money::add($status->totals['received'], $status->totals['waived'])))->toBe($status->totals['baki']);
});

it('counts two contracts of one customer apart', function () {
    $second = sellCng($this->units[1]->fresh(), [...$this->steps['sale'], 'cng_unit_id' => (string) $this->units[1]->id]);
    ($this->open)()->call('collect', 1)->call('saveCollection')->confirmNow()->assertHasNoErrors();
    expect(app(ContractCalculator::class)->due($this->contract))->toBe('302500.00')->and(app(ContractCalculator::class)->due($second))->toBe('330000.00');
});

it('prints a receipt with the kisti paid, the due left and the next kisti', function () {
    $payment = receiveKisti($this->contract, '40000');
    $this->get(route('print.receipts', $payment->operation_id))->assertOk()->assertSeeInOrder([
        Money::format('40000'), __('cng.receipt_kisti', ['number' => 1, 'date' => '10/01/2027']), Money::format('27500'), __('cng.receipt_kisti', ['number' => 2, 'date' => '10/02/2027']), Money::format('12500'),
        __('people.baki_on', ['date' => '20/12/2026']), Money::format('290000'), __('cng.receipt_next', ['date' => '10/02/2027']), Money::format('15000'),
    ])->assertDontSee(__('cng.receipt_all_paid'));

    $last = receiveKisti($this->contract, '290000');
    $this->get(route('print.receipts', $last->operation_id))->assertOk()->assertSee(__('cng.receipt_all_paid'))->assertDontSee(__('cng.next_kisti').',');
});

it('shows late kisti on the receipt too', function () {
    $this->travelTo(CarbonImmutable::parse('2027-02-15 11:00', 'Asia/Dhaka'));
    $payment = receiveKisti($this->contract, '27500');
    $this->get(route('print.receipts', $payment->operation_id))->assertSeeInOrder([__('cng.overdue'), Money::format('27500'), __('cng.receipt_next', ['date' => '10/03/2027'])]);
});
