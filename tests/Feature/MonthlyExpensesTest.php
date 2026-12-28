<?php

use App\Actions\Expenses\CorrectExpense;
use App\Actions\Expenses\PayRecurringExpense;
use App\Actions\Expenses\SaveRecurringExpense;
use App\Livewire\Expenses\FixedExpenseFormPage;
use App\Livewire\Expenses\MonthlyPage;
use App\Livewire\Home;
use App\Models\Expense;
use App\Models\ExpensePayment;
use App\Models\MoneyAccount;
use App\Models\RecurringExpense;
use App\Models\Staff;
use App\Models\User;
use App\Services\AccountsChecker;
use App\Services\Reminders;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-20 11:00', 'Asia/Dhaka'));
    $this->actingAs(User::factory()->owner()->create());
    recordMoney('owner_in', '100000', ['date' => '2026-09-01']);
    $this->form = fn (array $data = []): array => [...[
        'name' => 'Shop rent', 'expense_category_id' => (string) expenseName()->id, 'division' => 'common', 'amount' => '18000',
        'staff_id' => '', 'day_of_month' => '5', 'starts_on' => '2026-10', 'ends_on' => '',
    ], ...$data];
    $this->rent = app(SaveRecurringExpense::class)->handle(($this->form)());
    $this->pay = fn (string $period, array $data = [], ?string $id = null) => app(PayRecurringExpense::class)->handle($id ?? (string) Str::uuid(), $this->rent->id, $period, [
        'amount' => '18000', 'date' => '2026-12-20', 'pay' => 'all', 'paid_now' => '', 'advance_used' => '', 'lines' => [['money_account_id' => MoneyAccount::query()->orderBy('id')->value('id'), 'amount' => '']], 'note' => '', ...$data,
    ]);
});

afterEach(fn () => expect(app(AccountsChecker::class)->run())->toBe([]));

it('enters this month with Dilam or Baki thaklo', function (string $pay, int $payments) {
    $page = Livewire::test(MonthlyPage::class)->assertSee('Shop rent')->call('start', $this->rent->id, $pay)->assertSet('form.amount', '18000.00')->call('save')->assertHasNoErrors();
    expect($page->get('confirmMessage'))->toContain('Shop rent')->toContain('৳18,000');
    $page->confirmNow()->assertHasNoErrors();
    expect(Expense::sole())->recurring_expense_id->toBe($this->rent->id)->and(Expense::sole()->period->toDateString())->toBe('2026-12-01')->and(ExpensePayment::count())->toBe($payments);
})->with([['all', 1], ['none', 0]]);

it('changes the amount for one month only', function () {
    ($this->pay)('2026-12', ['amount' => '17000']);
    expect(Expense::sole()->amount)->toBe('17000.00')->and($this->rent->fresh()->amount)->toBe('18000.00');
});

it('refuses the same month twice, until the first is deleted', function () {
    $expense = ($this->pay)('2026-12');
    expect(fn () => ($this->pay)('2026-12'))->toThrow(ValidationException::class)->and(Expense::count())->toBe(1);
    correctDocument(CorrectExpense::class, $expense, null);
    ($this->pay)('2026-12');
    $november = ($this->pay)('2026-11');
    expect(fn () => correctDocument(CorrectExpense::class, $november, expenseForm('18000', ['period' => '2026-12'])))->toThrow(ValidationException::class);
});

it('saves a double tap on Dilam once', function () {
    $id = (string) Str::uuid();
    ($this->pay)('2026-12', [], $id);
    ($this->pay)('2026-12', [], $id);
    expect(Expense::count())->toBe(1);
});

it('is asked only from its first to its last month', function () {
    app(SaveRecurringExpense::class)->handle(($this->form)(['ends_on' => '2026-11']), $this->rent->id);
    $months = array_map(fn (string $month): int => RecurringExpense::query()->inMonth(CarbonImmutable::parse("{$month}-01"))->count(), ['2026-09', '2026-10', '2026-11', '2026-12']);
    expect($months)->toBe([0, 1, 1, 0])->and(fn () => ($this->pay)('2026-12'))->toThrow(ValidationException::class);
});

it('falls on the last day of a short month', function () {
    $rent = app(SaveRecurringExpense::class)->handle(($this->form)(['name' => 'Net', 'day_of_month' => '31']));
    expect($rent->dueOn(CarbonImmutable::parse('2027-02-01'))->toDateString())->toBe('2027-02-28')->and($rent->dueOn(CarbonImmutable::parse('2026-12-01'))->toDateString())->toBe('2026-12-31');
});

it('refuses wrong monthly expenses', function (array $data, string $field) {
    Livewire::test(FixedExpenseFormPage::class)->set('form', ($this->form)($data))->call('save')->assertHasErrors("form.{$field}");
})->with([[['name' => ''], 'name'], [['amount' => '0'], 'amount'], [['day_of_month' => '32'], 'day_of_month'], [['day_of_month' => '0'], 'day_of_month'], [['starts_on' => ''], 'starts_on'], [['ends_on' => '2026-09'], 'ends_on'], [['expense_category_id' => ''], 'expense_category_id']]);

it('takes the open advance off a monthly salary', function () {
    $staff = Staff::factory()->create();
    giveAdvance($staff, '3000');
    $salary = app(SaveRecurringExpense::class)->handle(($this->form)(['name' => 'Salary', 'amount' => '12000', 'staff_id' => (string) $staff->id]));
    Livewire::test(MonthlyPage::class)->call('start', $salary->id, 'all')->assertSet('form.advance_used', '3000.00')->assertSee('৳9,000')->call('save')->confirmNow()->assertHasNoErrors();
    expect(Expense::sole()->staff_id)->toBe($staff->id)->and(ExpensePayment::sole()->amount)->toBe('9000.00');
});

it('reminds on Home until it is entered', function () {
    $waiting = fn (): array => app(Reminders::class)->dueNow(auth()->user())->where('kind', 'missing')->pluck('date')->all();
    Livewire::test(Home::class)->assertSee('Shop rent');
    expect($waiting())->toBe(['2026-11-05', '2026-12-05']);
    ($this->pay)('2026-12', ['pay' => 'none']);
    ($this->pay)('2026-11');
    expect($waiting())->toBe([]);
    $this->actingAs(User::factory()->create());
    Livewire::test(Home::class)->assertDontSee('Shop rent');
});

it('is added, changed and deleted on the page', function () {
    Livewire::test(FixedExpenseFormPage::class)->set('form', ($this->form)(['name' => 'Internet', 'amount' => '1000']))->call('save')->confirmNow()->assertHasNoErrors()->assertRedirect(route('expenses.monthly'));
    Livewire::test(MonthlyPage::class)->assertSee('Internet');
    $net = RecurringExpense::query()->where('name', 'Internet')->sole();
    Livewire::test(FixedExpenseFormPage::class, ['recurringExpense' => $net])->assertSet('form.starts_on', '2026-10')->set('form.amount', '1200')->call('save')->confirmNow()->assertHasNoErrors();
    expect($net->fresh()->amount)->toBe('1200.00');
    Livewire::test(MonthlyPage::class)->call('askToDelete', $net->id)->confirmNow()->assertHasNoErrors();
    ($this->pay)('2026-12');
    Livewire::test(MonthlyPage::class)->call('askToDelete', $this->rent->id)->confirmNow()->assertHasErrors('item');
    expect(RecurringExpense::count())->toBe(1);
});

it('is only for the owner', function () {
    $this->actingAs(User::factory()->create());
    expect(fn () => app(SaveRecurringExpense::class)->handle(($this->form)()))->toThrow(AuthorizationException::class)->and(fn () => ($this->pay)('2026-12'))->toThrow(AuthorizationException::class);
});
