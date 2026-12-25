<?php

use App\Actions\Expenses\CorrectExpense;
use App\Actions\Expenses\CorrectExpensePayment;
use App\Actions\Expenses\RecordExpense;
use App\Enums\AccountCode;
use App\Enums\Division;
use App\Exceptions\BelowZeroException;
use App\Livewire\Expenses\EditExpensePage;
use App\Livewire\Expenses\EditExpensePaymentPage;
use App\Livewire\Expenses\ExpensesPage;
use App\Livewire\Expenses\NewPage;
use App\Livewire\Expenses\UnpaidPage;
use App\Livewire\Money\PayPage;
use App\Models\Expense;
use App\Models\ExpensePayment;
use App\Models\JournalLine;
use App\Models\MoneyAccount;
use App\Models\User;
use App\Services\AccountsChecker;
use App\Services\ExpenseCalculator;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-20 11:00', 'Asia/Dhaka'));
    $this->actingAs($this->owner = User::factory()->owner()->create());
    $this->cash = MoneyAccount::query()->orderBy('id')->firstOrFail();
    recordMoney('owner_in', '100000', ['date' => '2026-11-01']);
    $this->rent = expenseName();
    $this->due = fn (Expense $expense): string => app(ExpenseCalculator::class)->due($expense);
    $this->profit = fn (string $month): string => (string) JournalLine::query()->where('account_id', $this->rent->account_id)
        ->whereHas('entry', fn ($entry) => $entry->whereRaw("to_char(date, 'YYYY-MM') = ?", [$month]))->selectRaw('coalesce(sum(debit - credit), 0)::text as amount')->value('amount');
});

afterEach(fn () => expect(app(AccountsChecker::class)->run())->toBe([])->and(app(ExpenseCalculator::class)->total())->toBe(balanceOf(AccountCode::UnpaidBills)));

it('records an expense paid at once, in part, or not at all', function (string $pay, string $paid, string $unpaid) {
    $expense = recordExpense('4000', ['pay' => $pay, 'paid_now' => '1500']);
    expect(($this->due)($expense))->toBe($unpaid)->and($this->cash->balance())->toBe($paid)->and(balanceOf(AccountCode::UnpaidBills))->toBe($unpaid)
        ->and(ExpensePayment::count())->toBe($pay === 'none' ? 0 : 1);
})->with([['all', '96000.00', '0.00'], ['part', '98500.00', '2500.00'], ['none', '100000.00', '4000.00']]);

it('counts an expense in its own month and its money on the day it is paid', function () {
    $expense = recordExpense('18000', ['period' => '2026-11']);
    expect($expense->date->toDateString())->toBe('2026-11-30')->and($expense->payments->sole()->date->toDateString())->toBe('2026-12-20')
        ->and(($this->profit)('2026-11'))->toBe('18000.00')->and(($this->profit)('2026-12'))->toBe('0')
        ->and($this->cash->balance(CarbonImmutable::parse('2026-11-30')))->toBe('100000.00');
});

it('belongs to CNG, parts or the shop', function (Division $division) {
    recordExpense('100', ['division' => $division->value]);
    expect(JournalLine::query()->where('account_id', $this->rent->account_id)->sole()->division)->toBe($division);
})->with(Division::cases());

it('pays an unpaid bill later, never more than is owed', function () {
    $expense = recordExpense('4000', ['pay' => 'none', 'date' => '2026-12-10']);
    payExpense($expense, '1000');
    expect(($this->due)($expense))->toBe('3000.00')
        ->and(fn () => payExpense($expense, '3000.01'))->toThrow(ValidationException::class)
        ->and(fn () => payExpense($expense, '1', ['date' => '2026-12-09']))->toThrow(ValidationException::class);
    payExpense($expense, '3000');
    expect(($this->due)($expense))->toBe('0.00')->and($this->cash->balance())->toBe('96000.00');
});

it('refuses wrong expenses', function (array $data, string $field) {
    Livewire::test(NewPage::class)->set('form', expenseForm('100', $data))->call('save')->assertHasErrors("form.{$field}");
    expect(Expense::count())->toBe(0);
})->with([
    [['amount' => '0'], 'amount'], [['expense_category_id' => ''], 'expense_category_id'], [['division' => 'x'], 'division'], [['period' => '2027-01'], 'period'], [['period' => 'x'], 'period'],
    [['date' => '2026-12-21'], 'date'], [['date' => '2026-11-30'], 'date'], [['pay' => 'part', 'paid_now' => '100.01'], 'paid_now'], [['pay' => 'part', 'paid_now' => ''], 'paid_now'], [['pay' => 'x'], 'pay'],
]);

it('asks before an account goes below zero', function () {
    expect(fn () => app(RecordExpense::class)->handle((string) Str::uuid(), expenseForm('100001')))->toThrow(BelowZeroException::class)->and(Expense::count())->toBe(0);
});

it('corrects an expense and works out what is unpaid again', function () {
    $expense = recordExpense('4000', ['pay' => 'part', 'paid_now' => '1500']);
    $form = fn (array $data): array => [...['expense_category_id' => (string) $this->rent->id, 'division' => 'common', 'period' => '2026-12', 'amount' => '4000', 'note' => ''], ...$data];

    expect(fn () => correctDocument(CorrectExpense::class, $expense, $form(['amount' => '1499.99'])))->toThrow(ValidationException::class);
    correctDocument(CorrectExpense::class, $expense, $form(['amount' => '5000', 'period' => '2026-11']));
    expect(($this->due)($expense))->toBe('3500.00')->and(($this->profit)('2026-11'))->toBe('5000.00')->and(($this->profit)('2026-12'))->toBe('0.00');
    correctDocument(CorrectExpense::class, $expense->fresh(), $form(['amount' => '5000']));
    expect($expense->fresh()->date->toDateString())->toBe('2026-12-20');
});

it('does not move an expense to a month after its payment', function () {
    $expense = recordExpense('100', ['period' => '2026-11', 'date' => '2026-11-15']);
    expect(fn () => correctDocument(CorrectExpense::class, $expense, expenseForm('100', ['period' => '2026-12'])))->toThrow(ValidationException::class);
});

it('deletes an expense with its payments, listed first', function () {
    $expense = recordExpense('4000');
    Livewire::test(EditExpensePage::class, ['expense' => $expense])->set('form.reason', 'ভুল')->call('previewDelete')->assertSee(__('enums.item_type.expense_payment'))->confirmPreviewNow()->assertHasNoErrors();
    expect(Expense::query()->standing()->count())->toBe(0)->and(ExpensePayment::query()->standing()->count())->toBe(0)->and($this->cash->balance())->toBe('100000.00');
});

it('corrects and deletes a payment', function () {
    $expense = recordExpense('4000');
    $payment = $expense->payments->sole();
    Livewire::test(EditExpensePaymentPage::class, ['expensePayment' => $payment])->set('form.amount', '4000.01')->set('form.reason', 'ভুল')->call('previewChange')->assertHasErrors('form.amount')
        ->set('form.amount', '3000')->call('previewChange')->assertHasNoErrors()->confirmPreviewNow()->assertHasNoErrors();
    expect(($this->due)($expense))->toBe('1000.00');
    correctDocument(CorrectExpensePayment::class, $payment->fresh(), null);
    expect(($this->due)($expense))->toBe('4000.00');
});

it('is entered on the page, and paid from the list of unpaid bills', function () {
    $page = Livewire::test(NewPage::class)->set('form.expense_category_id', (string) $this->rent->id)->set('form.amount', '4,000')->set('form.pay', 'none')->call('save')->assertHasNoErrors();
    expect($page->get('confirmMessage'))->toContain('৳4,000');
    $page->confirmNow()->assertHasNoErrors();
    Livewire::test(PayPage::class)->assertSee(route('expenses.unpaid'))->assertSee('৳4,000');

    $expense = Expense::sole();
    Livewire::test(UnpaidPage::class)->assertSee('দোকান ভাড়া')->call('start', $expense->id)->assertSet('form.amount', '4000.00')->call('save')->confirmNow()->assertHasNoErrors()->assertDontSee('দোকান ভাড়া');
    expect(($this->due)($expense))->toBe('0.00');
});

it('lists expenses by month, name and division with the total of all pages', function () {
    recordExpense('4000');
    recordExpense('300', ['division' => 'cng', 'period' => '2026-11']);
    Livewire::test(ExpensesPage::class)->assertSee('৳4,000')->assertDontSee('৳300')->set('preset', 'last_month')->assertSee('৳300')->assertDontSee('৳4,000')
        ->set('division', 'parts')->assertDontSee('৳300');
});

it('is only for the owner', function () {
    $expense = recordExpense('100');
    $this->actingAs(User::factory()->create());
    expect(fn () => recordExpense('100'))->toThrow(AuthorizationException::class)->and(fn () => payExpense($expense, '1'))->toThrow(AuthorizationException::class);
    foreach ([route('expenses.new'), route('expenses.unpaid'), route('expenses.list'), route('expenses.monthly'), route('expenses.staff'), route('expenses.edit', $expense), route('expenses.payments.edit', $expense->payments->sole())] as $page) {
        $this->get($page)->assertForbidden();
    }
});

it('saves a double tap once', function () {
    $id = (string) Str::uuid();
    app(RecordExpense::class)->handle($id, expenseForm('100'));
    app(RecordExpense::class)->handle($id, expenseForm('100'));
    expect(Expense::count())->toBe(1)->and(ExpensePayment::count())->toBe(1);
});
