<?php

use App\Actions\Customers\CorrectCustomerPayment;
use App\Actions\Customers\ReceivePayment;
use App\Actions\Parts\CorrectPartSaleWaiver;
use App\Enums\AccountCode;
use App\Enums\Division;
use App\Livewire\Money\ReceivePage;
use App\Livewire\Parts\EditPartEventPage;
use App\Livewire\Parts\SalePage;
use App\Livewire\People\CustomerPage;
use App\Models\Account;
use App\Models\Customer;
use App\Models\CustomerPayment;
use App\Models\JournalLine;
use App\Models\MoneyAccount;
use App\Models\Operation;
use App\Models\Part;
use App\Models\PartSaleWaiver;
use App\Models\User;
use App\Services\AccountsChecker;
use App\Services\ContractCalculator;
use App\Services\LedgerService;
use App\Services\PartSaleCalculator;
use App\Support\Money;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-20 11:00', 'Asia/Dhaka'));
    $this->owner = User::factory()->owner()->create();
    $this->salesman = User::factory()->create();
    $this->actingAs($this->owner);
    $this->cash = MoneyAccount::query()->orderBy('id')->firstOrFail();
    $this->contract = goldenSale();
    $this->customer = $this->contract->customer;
    $this->mobil = Part::factory()->create(['name' => 'Mobil 4T']);
    buyParts([partRow($this->mobil, '100', '50000')]);
    $this->sale = sellParts([saleRow($this->mobil, '40', '650')], ['customer_id' => (string) $this->customer->id, 'paid_now' => '20000']);
    $this->calculator = app(PartSaleCalculator::class);
});

afterEach(fn () => expect(app(AccountsChecker::class)->run())->toBe([]));

it('receives a kisti and parts baki in one tap, on one printed receipt', function () {
    $before = $this->cash->balance();
    $operation = app(ReceivePayment::class)->handle((string) Str::uuid(), $this->customer->id, '2026-12-20', [$this->contract->id => '27500'], [['money_account_id' => $this->cash->id, 'amount' => '']], null, [$this->sale->id => '4000']);
    [$kisti, $parts] = CustomerPayment::query()->orderBy('id')->get()->all();

    expect([$kisti->receipt_no, $parts->receipt_no])->toBe(['R-00001', 'R-00002'])->and([$kisti->operation_id, $parts->operation_id])->toBe([$operation->id, $operation->id])
        ->and($parts)->contract_id->toBeNull()->part_sale_id->toBe($this->sale->id)->interest_part->toBe('0.00')
        ->and($this->calculator->sums([$this->sale->id])[$this->sale->id])->toMatchArray(['due' => '2000.00', 'paid' => '24000.00', 'waived' => '0.00'])
        ->and(app(ContractCalculator::class)->due($this->contract))->toBe('302500.00')
        ->and(Money::sub($this->cash->balance(), $before))->toBe('31500.00')
        ->and(app(LedgerService::class)->customerBalance($this->customer))->toBe('304500.00');
    expect(JournalLine::query()->whereHas('entry', fn ($entry) => $entry->where('source_type', 'customer_payment')->where('source_id', $parts->id))->pluck('division')->unique()->all())->toBe([Division::Parts]);
    $this->get(route('print.receipts', $operation))->assertOk()->assertSeeInOrder(['R-00001', 'K-00001', 'R-00002', $this->sale->sale_no, '৳31,500']);
});

it('prints a receipt for parts baki alone', function () {
    $payment = receivePartsBaki($this->sale, '1000');
    $this->actingAs($this->salesman)->get(route('print.receipts', $payment->operation_id))->assertOk()->assertSee($this->customer->name)->assertSee($this->sale->sale_no)->assertSee('৳5,000');
});

it('refuses wrong amounts on a parts bill', function (string $amount, string $date) {
    expect(fn () => receivePartsBaki($this->sale, $amount, $date))->toThrow(ValidationException::class)->and(CustomerPayment::count())->toBe(0);
})->with([['6000.01', '2026-12-20'], ['0', '2026-12-20'], ['x', '2026-12-20'], ['100', '2026-12-19'], ['100', '2026-12-21']]);

it('refuses the bill of someone else and a paid one', function () {
    $other = sellParts([saleRow($this->mobil, '1', '650')], ['customer_id' => (string) Customer::factory()->create()->id]);
    expect(fn () => app(ReceivePayment::class)->handle((string) Str::uuid(), $this->customer->id, '2026-12-20', [], [['money_account_id' => $this->cash->id, 'amount' => '']], null, [$other->id => '5']))->toThrow(ValidationException::class);
    receivePartsBaki($this->sale, '6000');
    expect(fn () => receivePartsBaki($this->sale, '1'))->toThrow(ValidationException::class);
});

it('saves a double tap once', function () {
    $id = (string) Str::uuid();
    foreach ([1, 2] as $tap) {
        app(ReceivePayment::class)->handle($id, $this->customer->id, '2026-12-20', [], [['money_account_id' => $this->cash->id, 'amount' => '']], null, [$this->sale->id => '100']);
    }
    expect(CustomerPayment::count())->toBe(1)->and(Operation::where('request_id', $id)->count())->toBe(1);
});

it('lists contracts and parts bills together on the page, oldest first', function () {
    $second = sellCng(buyCng([cngRow()])->units->sole(), ['customer_id' => (string) $this->customer->id, 'sale_price' => '1200', 'down_payment' => '0', 'interest_total' => '0']);
    sellParts([saleRow($this->mobil, '1', '650')], ['customer_id' => (string) $this->customer->id, 'paid_now' => '650']);
    $this->actingAs($this->salesman);

    Livewire::test(ReceivePage::class)->call('chooseCustomer', $this->customer->id)
        ->assertSeeInOrder([$this->contract->contract_no, $this->sale->sale_no, $second->contract_no])->assertDontSee('B-00002')
        ->assertSet("form.sales.{$this->sale->id}", '')->set("form.sales.{$this->sale->id}", '6000.01')->call('save')->assertHasErrors("form.sales.{$this->sale->id}")
        ->set("form.sales.{$this->sale->id}", '6000')->assertSee('৳6,000')->call('save')->confirmNow()->assertHasNoErrors();
    expect($this->calculator->due($this->sale))->toBe('0.00');
});

it('forgives parts baki as a parts loss', function () {
    $page = Livewire::test(SalePage::class, ['partSale' => $this->sale])->call('startMaf')->set('form.amount', '1500')->call('save')->assertHasErrors('form.reason')
        ->set('form.reason', 'পুরনো কাস্টমার')->call('save')->assertHasNoErrors();
    expect($page->get('confirmMessage'))->toContain('৳1,500');
    $page->confirmNow()->assertHasNoErrors()->assertSee('৳4,500');

    $line = JournalLine::query()->whereHas('entry', fn ($entry) => $entry->where('source_type', 'part_sale_waiver'))->where('debit', '>', 0)->sole();
    expect($line)->division->toBe(Division::Parts)->account_id->toBe(Account::fixed(AccountCode::SettlementLoss)->id)
        ->and($this->calculator->sums([$this->sale->id])[$this->sale->id])->toMatchArray(['due' => '4500.00', 'paid' => '20000.00', 'waived' => '1500.00'])
        ->and(CustomerPayment::count())->toBe(0);
});

it('refuses maf above the baki and from a salesman', function () {
    expect(fn () => waiveParts($this->sale, '6000.01'))->toThrow(ValidationException::class);
    $this->actingAs($this->salesman);
    expect(fn () => waiveParts($this->sale, '1'))->toThrow(AuthorizationException::class);
    Livewire::test(SalePage::class, ['partSale' => $this->sale])->assertDontSee(__('enums.adjustment_type.waiver'))->call('startMaf')->assertForbidden();
    expect(PartSaleWaiver::count())->toBe(0);
});

it('hides why something was forgiven from a salesman', function () {
    waiveParts($this->sale, '100', 'গোপন কারণ');
    $this->actingAs($this->salesman)->get(route('parts.sales.show', $this->sale))->assertOk()->assertSee('৳100')->assertDontSee('গোপন কারণ');
});

it('shows bills, payments and maf on the customer page', function () {
    receivePartsBaki($this->sale, '1000');
    waiveParts($this->sale, '500');
    Livewire::test(CustomerPage::class, ['customer' => $this->customer])->assertSee($this->sale->sale_no)->assertSee('৳4,500')
        ->assertSee('R-00001')->assertSee(route('parts.events.edit', ['part_sale_waiver', PartSaleWaiver::sole()->id]));
});

it('corrects and deletes a payment and maf', function () {
    $payment = receivePartsBaki($this->sale, '1000');
    $waiver = waiveParts($this->sale, '500');
    $lines = [['money_account_id' => $this->cash->id, 'amount' => '']];

    expect(fn () => correctDocument(CorrectCustomerPayment::class, $payment, ['date' => '2026-12-20', 'amount' => '5500.01', 'note' => '', 'lines' => $lines]))->toThrow(ValidationException::class)
        ->and(fn () => correctDocument(CorrectCustomerPayment::class, $payment, ['date' => '2026-12-19', 'amount' => '10', 'note' => '', 'lines' => $lines]))->toThrow(ValidationException::class)
        ->and(fn () => correctDocument(CorrectPartSaleWaiver::class, $waiver, ['date' => '2026-12-20', 'amount' => '5000.01', 'note' => 'x']))->toThrow(ValidationException::class);

    foreach ([[$payment, '5500', '0.00'], [$waiver, '250', '250.00']] as [$event, $amount, $due]) {
        Livewire::test(EditPartEventPage::class, ['type' => $event->getMorphClass(), 'id' => $event->id])->assertOk()
            ->set('form.amount', $amount)->set('form.reason', 'ভুল')->call('previewChange')->assertHasNoErrors()->confirmPreviewNow()->assertHasNoErrors();
        expect($this->calculator->due($this->sale))->toBe($due);
    }

    correctDocument(CorrectCustomerPayment::class, $payment->fresh(), null);
    correctDocument(CorrectPartSaleWaiver::class, $waiver->fresh(), null);
    expect($this->calculator->due($this->sale))->toBe('6000.00');
});

it('opens the edit pages only for the owner and only for parts', function () {
    $kisti = receiveKisti($this->contract, '100');
    $waiver = waiveParts($this->sale, '500');
    $this->get(route('parts.events.edit', ['customer_payment', $kisti->id]))->assertNotFound();
    $this->get(route('cng.events.edit', ['customer_payment', receivePartsBaki($this->sale, '1')->id]))->assertNotFound();
    $this->get(route('parts.events.edit', ['user', 1]))->assertNotFound();
    $this->actingAs($this->salesman)->get(route('parts.events.edit', ['part_sale_waiver', $waiver->id]))->assertForbidden();
});
