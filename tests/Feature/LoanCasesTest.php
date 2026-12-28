<?php

use App\Actions\Lending\CorrectLending;
use App\Actions\Lending\CorrectLendingCollection;
use App\Actions\Loans\ChangeLoanPlan;
use App\Actions\Loans\CloseLoan;
use App\Actions\Loans\CorrectLoanEntry;
use App\Actions\Loans\SaveLoan;
use App\Enums\LendingState;
use App\Enums\LoanEntryType;
use App\Enums\LoanState;
use App\Livewire\Loans\BorrowerPage;
use App\Livewire\Loans\LoanPage;
use App\Livewire\Loans\LoansPage;
use App\Livewire\Loans\MoneyBackPage;
use App\Models\Borrower;
use App\Models\Loan;
use App\Models\MoneyAccount;
use App\Models\User;
use App\Services\AccountsChecker;
use App\Services\LendingCalculator;
use App\Services\LoanCalculator;
use App\Services\ReportService;
use Carbon\CarbonImmutable;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;

/** Whole stories of a loan or a lending, from the first day to the last. */
beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-20 11:00', 'Asia/Dhaka'));
    $this->actingAs(User::factory()->owner()->create());
    $this->cash = MoneyAccount::query()->orderBy('id')->firstOrFail();
    $this->profit = fn (): string => app(ReportService::class)->profit(today()->subYears(3)->toImmutable(), today()->toImmutable())['total'];
    $this->details = fn (Loan $loan): array => app(LoanCalculator::class)->details(Loan::query()->findOrFail($loan->id));
    $this->plan = ['installments' => '10', 'installment_amount' => '11000', 'every_months' => '1', 'first_due_date' => '2026-12-25'];
});

afterEach(function () {
    expect(app(AccountsChecker::class)->run())->toBe([]);
});

it('settles a loan early with less interest than planned', function () {
    $loan = addLoan('100000', $this->plan);
    loanEntry(LoanEntryType::Repaid, $loan, '11000', ['principal' => '10000', 'interest' => '1000']);
    loanEntry(LoanEntryType::Repaid, $loan, '90700', ['principal' => '90000', 'interest' => '700']);

    expect(($this->details)($loan))->toMatchArray(['state' => LoanState::Completed, 'owed' => '0.00', 'next' => null, 'overdue' => '0.00', 'monthly' => '0.00', 'left_count' => 0, 'interest' => '1700.00', 'fits' => true])
        ->and(($this->profit)())->toBe('-1700.00')->and($this->cash->balance())->toBe('-1700.00')
        ->and(app(LoanCalculator::class)->dueNow())->toHaveCount(0);
});

it('opens a settled loan again when its last payment is deleted', function () {
    $loan = addLoan('100000', $this->plan);
    $last = loanEntry(LoanEntryType::Repaid, $loan, '100000');
    correctDocument(CorrectLoanEntry::class, $last, null);

    expect(($this->details)($loan))->toMatchArray(['state' => LoanState::Active, 'owed' => '100000.00', 'left_count' => 10])->and(($this->profit)())->toBe('0.00');
});

it('pays only interest, before and after all principal is back', function () {
    $loan = addLoan('1000');
    loanEntry(LoanEntryType::Repaid, $loan, '50', ['principal' => '0', 'interest' => '50']);
    expect(($this->details)($loan)['owed'])->toBe('1000.00');
    loanEntry(LoanEntryType::Repaid, $loan, '1000');
    loanEntry(LoanEntryType::Repaid, $loan, '20', ['principal' => '0', 'interest' => '20']);

    expect(($this->details)($loan))->toMatchArray(['state' => LoanState::Completed, 'owed' => '0.00', 'interest' => '70.00'])->and(($this->profit)())->toBe('-70.00');
});

it('takes money again on a completed loan', function () {
    $loan = addLoan('1000');
    loanEntry(LoanEntryType::Repaid, $loan, '1000');
    loanEntry(LoanEntryType::Taken, $loan, '300');

    expect(($this->details)($loan))->toMatchArray(['state' => LoanState::Active, 'owed' => '300.00', 'taken' => '1300.00']);
});

it('pays an old loan with a new one, and keeps both out of profit', function () {
    $old = addLoan('1000');
    $new = addLoan('1500', ['name' => 'New bank']);
    loanEntry(LoanEntryType::Repaid, $old, '1000');

    expect(($this->details)($old)['state'])->toBe(LoanState::Completed)->and(($this->details)($new)['owed'])->toBe('1500.00')
        ->and($this->cash->balance())->toBe('1500.00')->and(($this->profit)())->toBe('0.00');
});

it('leaves a bank charge to pay when all installments are paid', function () {
    $loan = addLoan('1000', ['installments' => '2', 'installment_amount' => '500', 'first_due_date' => '2026-12-20']);
    loanEntry(LoanEntryType::Interest, $loan, '40');
    loanEntry(LoanEntryType::Repaid, $loan, '1000');

    expect(($this->details)($loan))->toMatchArray(['state' => LoanState::Active, 'owed' => '40.00', 'fits' => false, 'next' => null]);
    app(ChangeLoanPlan::class)->handle((string) Str::uuid(), $loan->id, ['installments' => '1', 'installment_amount' => '', 'every_months' => '1', 'first_due_date' => '2026-12-25', 'interest_rate' => '']);
    expect(($this->details)($loan)['next'])->toMatchArray(['left' => '40.00'])->and(($this->details)($loan)['fits'])->toBeTrue();
});

it('is overdue in full when a CC passes its end date, and not when it is renewed', function () {
    $loan = addLoan('1000', ['kind' => 'cc', 'approved_amount' => '5000', 'end_date' => '2026-12-31']);
    $this->travelTo(CarbonImmutable::parse('2027-01-01 11:00', 'Asia/Dhaka'));
    expect(($this->details)($loan))->toMatchArray(['state' => LoanState::Overdue, 'overdue' => '1000.00']);

    app(SaveLoan::class)->handle(['name' => 'CC', 'lender' => 'BRAC Bank', 'kind' => 'cc', 'date' => '2026-12-20', 'approved_amount' => '8000', 'end_date' => '2027-12-31'], $loan->id);
    expect(($this->details)($loan))->toMatchArray(['state' => LoanState::Active, 'overdue' => '0.00', 'can_take' => '7000.00']);
});

it('owes again on a closed CC when its payment is corrected', function () {
    $loan = addLoan('1000', ['kind' => 'cc']);
    $paid = loanEntry(LoanEntryType::Repaid, $loan, '1000');
    app(CloseLoan::class)->handle($loan->id, true);
    correctDocument(CorrectLoanEntry::class, $paid, loanEntryForm('900'));

    expect(($this->details)($loan))->toMatchArray(['state' => LoanState::Active, 'owed' => '100.00']);
    loanEntry(LoanEntryType::Repaid, $loan, '100');
    expect(($this->details)($loan)['state'])->toBe(LoanState::Completed);
});

it('follows a wrong first amount: the plan says it no longer fits', function () {
    $loan = addLoan('100000', $this->plan);
    correctDocument(CorrectLoanEntry::class, $loan->entries()->sole(), loanEntryForm('10000'));

    expect(($this->details)($loan))->toMatchArray(['owed' => '10000.00', 'fits' => false]);
    Livewire::test(LoanPage::class, ['loan' => $loan->fresh()])->assertSee(__('loans.plan_does_not_fit'));
});

it('shows a finished loan only among the completed ones', function () {
    $loan = addLoan('1000', ['name' => 'Done']);
    loanEntry(LoanEntryType::Repaid, $loan, '1000');
    $page = Livewire::test(LoansPage::class);

    expect($page->viewData('open'))->toHaveCount(0)->and($page->viewData('completed'))->toHaveCount(1)->and($page->viewData('next'))->toBeNull();
});

it('does not call an amount typed too high interest when lent money comes back', function () {
    $free = lendMoney(Borrower::factory()->create(), '500');
    $agreed = lendMoney(Borrower::factory()->create(), '500', ['interest_type' => 'fixed', 'interest_value' => '50']);
    $calculator = app(LendingCalculator::class);

    expect($calculator->suggest($free, '5000'))->toBe(['principal' => '500.00', 'interest' => '0.00'])
        ->and($calculator->suggest($agreed, '5500'))->toBe(['principal' => '500.00', 'interest' => '50.00'])
        ->and($calculator->suggest($agreed, '550'))->toBe(['principal' => '500.00', 'interest' => '50.00']);

    Livewire::test(MoneyBackPage::class)->set('form.lending_id', (string) $free->id)->set('form.amount', '5000')->call('save')->assertHasErrors('form.principal');
});

it('returns a lending when the interest is let go, and still takes that interest later', function () {
    $lending = lendMoney(Borrower::factory()->create(), '1000', ['interest_type' => 'fixed', 'interest_value' => '100', 'return_date' => '2026-12-21']);
    receiveLending($lending, '1000', '1000', '0');
    $this->travelTo(CarbonImmutable::parse('2027-01-05 11:00', 'Asia/Dhaka'));
    $calculator = app(LendingCalculator::class);
    $sums = $calculator->sums([$lending->id])[$lending->id];

    expect($calculator->state($lending, $sums))->toBe(LendingState::Returned)->and($sums['interest_left'])->toBe('100.00')->and($calculator->dueBack())->toHaveCount(0)->and(($this->profit)())->toBe('0.00');
    receiveLending($lending, '60', '0', '60');
    expect(($this->profit)())->toBe('60.00');
});

it('keeps several lendings of one person apart', function () {
    $borrower = Borrower::factory()->create();
    $first = lendMoney($borrower, '1000', ['return_date' => '2026-12-20']);
    $second = lendMoney($borrower, '400');
    receiveLending($second, '400', '400', '0');
    $sums = app(LendingCalculator::class)->sums([$first->id, $second->id]);

    expect($sums[$first->id]['left'])->toBe('1000.00')->and($sums[$second->id]['left'])->toBe('0.00');
    Livewire::test(BorrowerPage::class, ['borrower' => $borrower])->assertSee('৳1,000')->assertOk();
});

it('moves a lending with money back to the right person', function () {
    [$wrong, $right] = Borrower::factory()->count(2)->create();
    $lending = lendMoney($wrong, '1000');
    $back = receiveLending($lending, '300', '300', '0');
    correctDocument(CorrectLending::class, $lending, lendingForm($right, '1000'));
    correctDocument(CorrectLendingCollection::class, $back, null);

    expect(app(LendingCalculator::class)->sums([$lending->id])[$lending->id]['left'])->toBe('1000.00');
});

it('refuses to delete a lending while money back on it counts', function () {
    $lending = lendMoney(Borrower::factory()->create(), '1000');
    receiveLending($lending, '300', '300', '0');

    expect(fn () => correctDocument(CorrectLending::class, $lending, null))->toThrow(ValidationException::class);
});
