<?php

use App\Actions\Expenses\SaveRecurringExpense;
use App\Livewire\Home;
use App\Livewire\RemindersPage;
use App\Models\Borrower;
use App\Models\Customer;
use App\Models\Part;
use App\Models\User;
use App\Services\Reminders;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Livewire\Livewire;

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-20 11:00', 'Asia/Dhaka'));
    $this->owner = User::factory()->owner()->create();
    $this->actingAs($this->owner);
    recordMoney('owner_in', '2000000', ['date' => '2026-12-01']);
    $this->groups = fn (): Collection => collect(app(Reminders::class)->groups(auth()->user()));
    $this->rows = fn (string $kind): array => ($this->groups)()->flatMap(fn (Collection $rows, string $group): array => $rows->where('kind', $kind)
        ->map(fn (array $row): array => [$group, $row['date'], $row['amount'], $row['collect']])->all())->all();
});

it('says so when there is nothing', function () {
    expect(($this->groups)()->all())->toBe([]);
    Livewire::test(RemindersPage::class)->assertSee(__('reminders.none'));
    $this->get(route('home'))->assertOk()->assertSee('aria-label="'.__('reminders.title').'"', false);
});

it('moves an instalment from later to soon, today and late, and drops it when it is paid', function () {
    $contract = sellCng(buyCng([cngRow()])->units->sole(), ['first_due_date' => '2027-01-20']);
    expect(($this->rows)('kisti'))->toBe([['later', '2027-01-20', '27500.00', true]]);

    $this->travelTo(CarbonImmutable::parse('2027-01-13 11:00', 'Asia/Dhaka'));
    expect(($this->rows)('kisti'))->toBe([['soon', '2027-01-20', '27500.00', true]]);

    $this->travelTo(CarbonImmutable::parse('2027-01-20 11:00', 'Asia/Dhaka'));
    expect(($this->rows)('kisti'))->toBe([['today', '2027-01-20', '27500.00', true], ['later', '2027-02-20', '27500.00', true]]);

    $this->travelTo(CarbonImmutable::parse('2027-01-23 11:00', 'Asia/Dhaka'));
    expect(($this->rows)('kisti')[0])->toBe(['late', '2027-01-20', '27500.00', true]);
    Livewire::test(RemindersPage::class)->assertSee(__('reminders.days_late', ['days' => 3]))->assertSee(route('cng.contracts.show', $contract))->assertSeeHtml('tel:'.$contract->customer->phone);

    receiveKisti($contract, '27500');
    expect(($this->rows)('kisti'))->toBe([['later', '2027-02-20', '27500.00', true]]);
});

it('shows the loan installments and money lent with their days', function () {
    addLoan('10000', ['installments' => '10', 'installment_amount' => '1000', 'first_due_date' => '2026-12-20']);
    addLoan('500', ['name' => 'Friend']);
    lendMoney(Borrower::factory()->create(), '1000', ['date' => '2026-12-01', 'return_date' => '2026-12-18']);
    lendMoney(Borrower::factory()->create(), '700');

    expect(($this->rows)('loan'))->toBe([['today', '2026-12-20', '1000.00', false], ['later', '2027-01-20', '1000.00', false], ['undated', null, '500.00', false]])
        ->and(($this->rows)('lent'))->toBe([['late', '2026-12-18', '1000.00', true], ['undated', null, '700.00', true]]);
});

it('shows monthly expenses of last, this and next month until they are entered', function () {
    app(SaveRecurringExpense::class)->handle([
        'name' => 'Shop rent', 'expense_category_id' => (string) expenseName()->id, 'division' => 'common', 'amount' => '18000', 'staff_id' => '', 'day_of_month' => '31', 'starts_on' => '2026-12', 'ends_on' => '',
    ]);
    expect(($this->rows)('missing'))->toBe([['later', '2026-12-31', '18000.00', false], ['later', '2027-01-31', '18000.00', false]]);

    $this->travelTo(CarbonImmutable::parse('2027-01-01 11:00', 'Asia/Dhaka'));
    expect(($this->rows)('missing')[0])->toBe(['late', '2026-12-31', '18000.00', false]);
});

it('shows dues without a date, and never counts an instalment twice', function () {
    $customer = Customer::factory()->create();
    sellCng(buyCng([cngRow()])->units->sole(), ['customer_id' => (string) $customer->id]);
    expect(($this->rows)('customer'))->toBe([]);

    $part = Part::factory()->create();
    buyParts([partRow($part, '10', '1000')], ['paid_now' => '400']);
    sellParts([saleRow($part, '1', '300')], ['customer_id' => (string) $customer->id, 'paid_now' => '100']);
    recordExpense('900', ['pay' => 'none']);

    expect(($this->rows)('customer'))->toBe([['undated', null, '200.00', true]])
        ->and(($this->rows)('supplier'))->toContain(['undated', null, '600.00', false])
        ->and(($this->rows)('expense'))->toBe([['undated', null, '900.00', false]]);
});

it('counts late and today on the bell, and shows a salesman only the instalments', function () {
    sellCng(buyCng([cngRow()])->units->sole(), ['first_due_date' => '2026-12-20']);
    addLoan('10000', ['installments' => '10', 'installment_amount' => '1000', 'first_due_date' => '2026-12-20']);
    recordExpense('900', ['pay' => 'none']);
    $this->get(route('reminders'))->assertOk()->assertSee(__('reminders.bell', ['count' => 2]));

    $this->actingAs(User::factory()->create());
    $this->get(route('reminders'))->assertOk()->assertSee(__('reminders.bell', ['count' => 1]))->assertDontSee('Bank loan')->assertDontSee(__('reminders.group.undated'));
    expect(($this->groups)()->collapse()->pluck('kind')->unique()->all())->toBe(['kisti']);
    Livewire::test(Home::class)->assertSee('K-00001')->assertDontSee('Bank loan');
});
