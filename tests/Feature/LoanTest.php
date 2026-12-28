<?php

use App\Actions\Loans\AddLoan;
use App\Actions\Loans\ChangeLoanPlan;
use App\Actions\Loans\CloseLoan;
use App\Actions\Loans\CorrectLoanEntry;
use App\Actions\Loans\DeleteLoan;
use App\Actions\Loans\SaveLoan;
use App\Actions\Loans\SaveLoanEntry;
use App\Enums\AccountCode;
use App\Enums\LoanEntryType;
use App\Enums\LoanState;
use App\Exceptions\BelowZeroException;
use App\Models\JournalEntry;
use App\Models\JournalLine;
use App\Models\Loan;
use App\Models\LoanEntry;
use App\Models\MoneyAccount;
use App\Models\User;
use App\Services\AccountsChecker;
use App\Services\LedgerService;
use App\Services\LoanCalculator;
use App\Services\ReportService;
use App\Support\Money;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-20 11:00', 'Asia/Dhaka'));
    $this->actingAs(User::factory()->owner()->create());
    $this->cash = MoneyAccount::query()->orderBy('id')->firstOrFail();
    $this->profit = fn (): string => app(ReportService::class)->profit(today()->subYears(2)->toImmutable(), today()->toImmutable())['total'];
    $this->details = fn (Loan $loan): array => app(LoanCalculator::class)->details(Loan::query()->findOrFail($loan->id));
    $this->plan = ['installments' => '10', 'installment_amount' => '11000', 'every_months' => '1', 'first_due_date' => '2026-12-25'];
});

it('takes principal off what is owed and only interest off the profit (worked examples 1 and 5)', function () {
    $loan = addLoan('1000000');
    $payment = loanEntry(LoanEntryType::Repaid, $loan, '47000', ['principal' => '38000', 'interest' => '9000']);

    expect(($this->details)($loan)['owed'])->toBe('962000.00')->and($this->cash->balance())->toBe('953000.00')->and(($this->profit)())->toBe('-9000.00')
        ->and(app(LedgerService::class)->loanBalances([$loan->id]))->toBe([$loan->id => '962000.00'])
        ->and(app(AccountsChecker::class)->run())->toBe([]);

    correctDocument(CorrectLoanEntry::class, $payment, null);
    expect(($this->details)($loan)['owed'])->toBe('1000000.00')->and($this->cash->balance())->toBe('1000000.00')->and(($this->profit)())->toBe('0.00')->and(app(AccountsChecker::class)->run())->toBe([]);
});

it('never counts the interest of a CC twice (worked examples 2 and 4)', function () {
    $loan = addLoan('500000', ['kind' => 'cc']);
    loanEntry(LoanEntryType::Repaid, $loan, '200000');
    loanEntry(LoanEntryType::Interest, $loan, '12400');

    expect(($this->details)($loan)['owed'])->toBe('312400.00')->and(($this->profit)())->toBe('-12400.00')
        ->and(app(LoanCalculator::class)->suggest($loan->fresh(), '312400', today()->toImmutable()))->toBe(['principal' => '312400.00', 'interest' => '0.00']);

    recordMoney('owner_in', '12400');
    loanEntry(LoanEntryType::Repaid, $loan, '312400');
    expect(($this->details)($loan))->toMatchArray(['owed' => '0.00', 'state' => LoanState::Active])->and(($this->profit)())->toBe('-12400.00')->and(app(AccountsChecker::class)->run())->toBe([]);
});

it('names the loan on every line of loans taken', function () {
    $loan = addLoan('500');
    loanEntry(LoanEntryType::Interest, $loan, '10');
    loanEntry(LoanEntryType::Repaid, $loan, '100');

    expect(JournalLine::query()->whereHas('account', fn ($account) => $account->where('code', '2300'))->pluck('loan_id')->all())->toBe([$loan->id, $loan->id, $loan->id]);
});

it('moves no cash for a loan that was already running', function () {
    $loan = addLoan('300000', ['already_running' => '1', 'date' => '2024-03-01', 'owed_on' => '2026-12-20']);

    expect($this->cash->balance())->toBe('0.00')->and(balanceOf(AccountCode::LoansTaken))->toBe('300000.00')->and(balanceOf(AccountCode::OwnerCapital))->toBe('-300000.00')->and(($this->profit)())->toBe('0.00')
        ->and(($this->details)($loan))->toMatchArray(['taken' => '300000.00', 'repaid' => '0.00', 'interest' => '0.00', 'was_running' => true])
        ->and($loan->date->toDateString())->toBe('2024-03-01');
});

it('refuses a loan that cannot be right', function (array $change, string $field) {
    try {
        addLoan('100000', $change);
        $this->fail('It was saved.');
    } catch (ValidationException $exception) {
        expect(array_keys($exception->errors()))->toContain($field);
    }
    expect(Loan::query()->count())->toBe(0)->and($this->cash->balance())->toBe('0.00');
})->with([
    'no name' => [['name' => ' '], 'name'],
    'no lender' => [['lender' => ''], 'lender'],
    'an unknown kind' => [['kind' => 'gold'], 'kind'],
    'no amount' => [['amount' => '0'], 'amount'],
    'tomorrow' => [['date' => '2026-12-21'], 'date'],
    'owed before it began' => [['already_running' => '1', 'owed_on' => '2026-12-19'], 'owed_on'],
    'a wrong rate' => [['interest_rate' => '100.01'], 'interest_rate'],
    'a CC that ends before it began' => [['kind' => 'cc', 'end_date' => '2026-12-19'], 'end_date'],
    'half a plan' => [['installments' => '10'], 'first_due_date'],
    'installments without an amount' => [['installments' => '10', 'first_due_date' => '2027-01-05'], 'installment_amount'],
    'too many installments' => [['installments' => '601', 'installment_amount' => '1000', 'first_due_date' => '2027-01-05'], 'installments'],
    'an unknown time between' => [['installments' => '10', 'installment_amount' => '11000', 'every_months' => '2', 'first_due_date' => '2027-01-05'], 'every_months'],
    'due before the money came' => [['installments' => '10', 'installment_amount' => '11000', 'first_due_date' => '2026-12-19'], 'first_due_date'],
    'installments too small' => [['installments' => '10', 'installment_amount' => '1000', 'interest_rate' => '12', 'first_due_date' => '2027-01-05'], 'installment_amount'],
]);

it('refuses an entry that cannot be right', function (LoanEntryType $type, string $amount, array $change, string $field) {
    $loan = addLoan('1000');
    try {
        loanEntry($type, $loan, $amount, $change);
        $this->fail('It was saved.');
    } catch (ValidationException $exception) {
        expect(array_keys($exception->errors()))->toContain($field);
    }
    expect(LoanEntry::query()->count())->toBe(1)->and($this->cash->balance())->toBe('1000.00');
})->with([
    'a wrong split' => [LoanEntryType::Repaid, '500', ['principal' => '400', 'interest' => '99'], 'principal'],
    'interest left empty' => [LoanEntryType::Repaid, '500', ['principal' => '500', 'interest' => ''], 'interest'],
    'more than is owed' => [LoanEntryType::Repaid, '1000.01', [], 'principal'],
    'before the loan began' => [LoanEntryType::Repaid, '10', ['date' => '2026-12-19'], 'date'],
    'tomorrow' => [LoanEntryType::Taken, '10', ['date' => '2026-12-21'], 'date'],
    'no amount' => [LoanEntryType::Interest, '', [], 'amount'],
]);

it('does not let more be paid back than was owed on any day', function () {
    $loan = addLoan('1000', ['date' => '2026-12-01']);
    $more = loanEntry(LoanEntryType::Taken, $loan, '500', ['date' => '2026-12-10']);
    expect(fn () => loanEntry(LoanEntryType::Repaid, $loan, '1200', ['date' => '2026-12-09']))->toThrow(ValidationException::class);
    loanEntry(LoanEntryType::Repaid, $loan, '1200', ['date' => '2026-12-10']);
    $entries = JournalEntry::query()->count();

    expect(fn () => correctDocument(CorrectLoanEntry::class, $more, null))->toThrow(ValidationException::class)
        ->and(fn () => correctDocument(CorrectLoanEntry::class, $more, loanEntryForm('500', ['date' => '2026-12-11'])))->toThrow(ValidationException::class)
        ->and(fn () => correctDocument(CorrectLoanEntry::class, $more, loanEntryForm('199.99', ['date' => '2026-12-10'])))->toThrow(ValidationException::class)
        ->and(JournalEntry::query()->count())->toBe($entries);

    correctDocument(CorrectLoanEntry::class, $more, loanEntryForm('200', ['date' => '2026-12-10']));
    expect(($this->details)($loan)['owed'])->toBe('0.00')->and(app(AccountsChecker::class)->run())->toBe([]);
});

it('corrects each kind and keeps the old entry in the books', function (LoanEntryType $type, string $owed, string $cash) {
    $loan = addLoan('1000');
    $entry = loanEntry($type, $loan, '100');
    correctDocument(CorrectLoanEntry::class, $entry, loanEntryForm('150', $type === LoanEntryType::Repaid ? ['principal' => '120', 'interest' => '30'] : []));

    expect(($this->details)($loan)['owed'])->toBe($owed)->and($this->cash->balance())->toBe($cash)
        ->and(JournalEntry::query()->whereNotNull('reverses_id')->count())->toBe(1)->and(app(AccountsChecker::class)->run())->toBe([]);

    correctDocument(CorrectLoanEntry::class, $entry->fresh(), null);
    expect(($this->details)($loan)['owed'])->toBe('1000.00')->and($this->cash->balance())->toBe('1000.00')->and($entry->fresh()->cancelled_by)->toBe(auth()->id());
})->with([[LoanEntryType::Taken, '1150.00', '1150.00'], [LoanEntryType::Repaid, '880.00', '850.00'], [LoanEntryType::Interest, '1150.00', '1000.00']]);

it('saves a double tap once, and refuses a repeat the owner has not seen', function () {
    $id = (string) Str::uuid();
    $loan = app(AddLoan::class)->handle($id, loanForm('1000'));
    expect(app(AddLoan::class)->handle($id, loanForm('1000'))->id)->toBe($loan->id)->and(Loan::query()->count())->toBe(1);

    $id = (string) Str::uuid();
    $pay = fn (string $id, array $seen) => app(SaveLoanEntry::class)->handle($id, LoanEntryType::Repaid, $loan->id, loanEntryForm('100'), true, $seen);
    $payment = $pay($id, []);
    expect($pay($id, [])->id)->toBe($payment->id)->and(fn () => $pay((string) Str::uuid(), []))->toThrow(ValidationException::class);
    $pay((string) Str::uuid(), [$payment->id]);
    expect(($this->details)($loan)['owed'])->toBe('800.00');
});

it('asks before an account goes below zero', function () {
    $loan = addLoan('1000');
    recordMoney('owner_out', '950');
    expect(fn () => loanEntry(LoanEntryType::Repaid, $loan, '100', [], false))->toThrow(BelowZeroException::class);
    loanEntry(LoanEntryType::Repaid, $loan, '100');
    expect($this->cash->balance())->toBe('-50.00');
});

it('covers the oldest installment first and is overdue from the day after', function () {
    $loan = addLoan('100000', $this->plan);
    expect(($this->details)($loan))->toMatchArray(['state' => LoanState::Active, 'overdue' => '0.00', 'left_count' => 10, 'monthly' => '11000.00', 'fits' => true])
        ->and(($this->details)($loan)['next'])->toMatchArray(['due_date' => '2026-12-25', 'left' => '11000.00']);

    loanEntry(LoanEntryType::Repaid, $loan, '4000', ['principal' => '3000', 'interest' => '1000']);
    $this->travelTo(CarbonImmutable::parse('2026-12-25 23:00', 'Asia/Dhaka'));
    expect(($this->details)($loan)['state'])->toBe(LoanState::Active)->and(app(LoanCalculator::class)->dueNow())->toHaveCount(1);
    $this->travelTo(CarbonImmutable::parse('2026-12-26 00:10', 'Asia/Dhaka'));
    expect(($this->details)($loan))->toMatchArray(['state' => LoanState::Overdue, 'overdue' => '7000.00']);

    loanEntry(LoanEntryType::Repaid, $loan, '18000', ['principal' => '16000', 'interest' => '2000']);
    expect(($this->details)($loan))->toMatchArray(['state' => LoanState::Active, 'overdue' => '0.00', 'left_count' => 8])->and(app(LoanCalculator::class)->dueNow())->toHaveCount(0);
});

it('is completed when nothing is owed, also with rows left', function () {
    $loan = addLoan('100000', $this->plan);
    loanEntry(LoanEntryType::Repaid, $loan, '100000');
    $this->travelTo(CarbonImmutable::parse('2027-06-01 11:00', 'Asia/Dhaka'));

    expect(($this->details)($loan))->toMatchArray(['state' => LoanState::Completed, 'overdue' => '0.00', 'next' => null, 'left_count' => 0, 'monthly' => '0.00']);
});

it('starts a new plan from what is owed, and keeps the old one', function () {
    $loan = addLoan('100000', $this->plan);
    loanEntry(LoanEntryType::Repaid, $loan, '61000', ['principal' => '60000', 'interest' => '1000']);
    expect(($this->details)($loan)['fits'])->toBeFalse();
    loanEntry(LoanEntryType::Taken, $loan, '20000');
    expect(($this->details)($loan)['fits'])->toBeFalse();

    $new = ['installments' => '6', 'installment_amount' => '10500', 'every_months' => '1', 'first_due_date' => '2027-01-25', 'interest_rate' => ''];
    app(ChangeLoanPlan::class)->handle((string) Str::uuid(), $loan->id, $new);
    $details = ($this->details)($loan);
    expect($loan->plans()->count())->toBe(2)->and($loan->fresh()->plan)->starts_on->toDateString()->toBe('2026-12-21')->principal->toBe('60000.00')
        ->and($details)->toMatchArray(['left_count' => 6, 'fits' => true, 'monthly' => '10500.00'])
        ->and(array_column($details['rows'], 'covered'))->toBe(array_fill(0, 6, '0.00'));

    $this->travelTo(CarbonImmutable::parse('2026-12-21 11:00', 'Asia/Dhaka'));
    loanEntry(LoanEntryType::Repaid, $loan, '10500', ['principal' => '10000', 'interest' => '500']);
    expect(($this->details)($loan)['left_count'])->toBe(5);
});

it('never asks for more than is owed after extra principal, and says the plan no longer fits', function () {
    $this->travelTo(CarbonImmutable::parse('2027-02-01 11:00', 'Asia/Dhaka'));
    $loan = addLoan('100000', ['date' => '2026-01-01', 'interest_rate' => '12', 'installments' => '12', 'installment_amount' => '8885', 'first_due_date' => '2026-02-01']);
    loanEntry(LoanEntryType::Repaid, $loan, '50000', ['date' => '2026-02-01', 'principal' => '49000', 'interest' => '1000']);
    expect(($this->details)($loan)['fits'])->toBeFalse();

    foreach (['2026-08-01' => '510', '2026-09-01' => '426.25', '2026-10-01' => '341.66', '2026-11-01' => '256.23', '2026-12-01' => '169.94'] as $date => $interest) {
        loanEntry(LoanEntryType::Repaid, $loan, '8885', ['date' => $date, 'principal' => bcsub('8885', $interest, 2), 'interest' => $interest]);
    }

    $details = ($this->details)($loan);
    $openInterest = Money::sum(array_map(fn (array $row): string => bccomp($row['interest'], $row['covered'], 2) > 0 ? bcsub($row['interest'], $row['covered'], 2) : '0', $details['rows']));
    expect($details['owed'])->toBe('8279.08')->and($details['fits'])->toBeFalse()
        ->and($details['overdue'])->toBe(Money::add('8279.08', $openInterest))
        ->and(app(LoanCalculator::class)->dueNow()->sole()['amount'])->toBe($details['overdue'])
        ->and(app(LoanCalculator::class)->suggest($loan->fresh(), '12193.46', today()->toImmutable()))->toBe(['principal' => '8279.08', 'interest' => $openInterest]);
});

it('fits the plan while the lender only divides the payments differently', function () {
    $this->travelTo(CarbonImmutable::parse('2027-06-01 11:00', 'Asia/Dhaka'));
    $loan = addLoan('100000', ['date' => '2026-12-05', 'installments' => '60', 'installment_amount' => '2225', 'first_due_date' => '2027-01-01']);

    foreach (['01' => '1000', '02' => '988', '03' => '975', '04' => '963', '05' => '950', '06' => '938'] as $month => $interest) {
        loanEntry(LoanEntryType::Repaid, $loan, '2225', ['date' => "2027-{$month}-01", 'principal' => bcsub('2225', $interest, 2), 'interest' => $interest]);
        expect(($this->details)($loan)['fits'])->toBeTrue();
    }
});

it('says the plan no longer fits when a forgotten payment is dated before it', function () {
    $loan = addLoan('1000000', ['date' => '2026-10-01', 'interest_rate' => '9']);
    app(ChangeLoanPlan::class)->handle((string) Str::uuid(), $loan->id, ['installments' => '24', 'installment_amount' => '47000', 'every_months' => '1', 'first_due_date' => '2027-01-01', 'interest_rate' => '9']);
    expect(($this->details)($loan)['fits'])->toBeTrue();
    loanEntry(LoanEntryType::Repaid, $loan, '47000', ['date' => '2026-11-01', 'principal' => '39500', 'interest' => '7500']);
    expect(($this->details)($loan)['fits'])->toBeFalse();
});

it('moves the first day of the plan with the first entry of the loan', function () {
    $loan = addLoan('1000000', ['interest_rate' => '9', 'installments' => '24', 'installment_amount' => '47000', 'first_due_date' => '2026-12-27']);
    app(SaveLoan::class)->handle(['name' => 'Bank loan', 'lender' => 'BRAC Bank', 'kind' => 'term', 'date' => '2026-11-20', 'interest_rate' => '9'], $loan->id);
    correctDocument(CorrectLoanEntry::class, $loan->entries()->sole(), loanEntryForm('1000000', ['date' => '2026-11-20']));
    loanEntry(LoanEntryType::Repaid, $loan, '47000', ['date' => '2026-12-15', 'principal' => '39500', 'interest' => '7500']);

    expect($loan->fresh()->plan->starts_on->toDateString())->toBe('2026-11-20')->and(($this->details)($loan))->toMatchArray(['left_count' => 23, 'fits' => true]);
});

it('refuses a plan for a CC and for a loan with nothing owed', function () {
    $new = ['installments' => '1', 'installment_amount' => '', 'every_months' => '1', 'first_due_date' => '2027-01-25', 'interest_rate' => ''];
    $paid = addLoan('100');
    loanEntry(LoanEntryType::Repaid, $paid, '100');

    foreach ([addLoan('100', ['kind' => 'cc']), $paid] as $loan) {
        expect(fn () => app(ChangeLoanPlan::class)->handle((string) Str::uuid(), $loan->id, $new))->toThrow(ValidationException::class);
    }
});

it('closes a CC only at zero, and opens it again', function () {
    $loan = addLoan('1000', ['kind' => 'cc', 'approved_amount' => '5000', 'end_date' => '2026-12-22']);
    expect(($this->details)($loan)['can_take'])->toBe('4000.00')->and(fn () => app(CloseLoan::class)->handle($loan->id, true))->toThrow(ValidationException::class);
    loanEntry(LoanEntryType::Repaid, $loan, '1000');
    app(CloseLoan::class)->handle($loan->id, true);
    expect(($this->details)($loan)['state'])->toBe(LoanState::Completed)->and(fn () => loanEntry(LoanEntryType::Taken, $loan, '10'))->toThrow(ValidationException::class);

    app(CloseLoan::class)->handle($loan->id, false);
    loanEntry(LoanEntryType::Taken, $loan, '10');
    $this->travelTo(CarbonImmutable::parse('2026-12-22 11:00', 'Asia/Dhaka'));
    expect(($this->details)($loan)['state'])->toBe(LoanState::Active);
    $this->travelTo(CarbonImmutable::parse('2026-12-23 11:00', 'Asia/Dhaka'));
    expect(($this->details)($loan))->toMatchArray(['state' => LoanState::Overdue, 'overdue' => '10.00']);
});

it('changes the details of a loan, but not the start past its first entry', function () {
    $loan = addLoan('1000', ['date' => '2026-12-01']);
    $form = ['name' => 'New name', 'lender' => 'City Bank', 'kind' => 'business', 'date' => '2026-11-30', 'approved_amount' => '5000', 'interest_rate' => '9.5', 'reference' => 'A-1', 'end_date' => '', 'note' => ''];
    app(SaveLoan::class)->handle($form, $loan->id);
    expect($loan->fresh())->name->toBe('New name')->interest_rate->toBe('9.50')
        ->and(fn () => app(SaveLoan::class)->handle([...$form, 'date' => '2026-12-02'], $loan->id))->toThrow(ValidationException::class);
});

it('deletes a loan only while no entry on it counts', function () {
    $loan = addLoan('1000');
    expect(fn () => app(DeleteLoan::class)->handle($loan->id))->toThrow(ValidationException::class);
    correctDocument(CorrectLoanEntry::class, $loan->entries()->sole(), null);
    app(DeleteLoan::class)->handle($loan->id);

    expect(Loan::query()->listed()->count())->toBe(0)->and(app(AccountsChecker::class)->run())->toBe([])
        ->and(fn () => loanEntry(LoanEntryType::Taken, $loan, '10'))->toThrow(ValidationException::class);
});

it('counts loan interest as an expense wherever expenses are added up', function () {
    $loan = addLoan('1000');
    loanEntry(LoanEntryType::Interest, $loan, '310');
    $reports = app(ReportService::class);
    [$from, $to] = [today()->startOfMonth()->toImmutable(), today()->toImmutable()];

    expect($reports->totals($from, $to)['expenses'])->toBe('310.00')
        ->and($reports->monthSummary($from)['daily_cost'])->toBe('10.00')
        ->and($reports->expensesByName($from, $to))->toBe([['name' => __('accounts.6930'), 'cng' => '0.00', 'parts' => '0.00', 'common' => '310.00', 'total' => '310.00']]);
});

it('finds a planted difference between a loan and the books', function () {
    addLoan('1000', ['name' => 'BRAC term']);
    expect(app(AccountsChecker::class)->run())->toBe([]);
    DB::statement('update loan_entries set amount = amount + 1, principal = principal + 1');
    expect(collect(app(AccountsChecker::class)->run())->firstWhere('key', 'loans.check_loan_differs')['data']['name'])->toBe('BRAC term');
});

it('is only for the owner', function () {
    $loan = addLoan('1000');
    $this->actingAs(User::factory()->salesman()->create());

    foreach ([
        fn () => addLoan('1'), fn () => loanEntry(LoanEntryType::Repaid, $loan, '1'), fn () => app(CloseLoan::class)->handle($loan->id, true), fn () => app(DeleteLoan::class)->handle($loan->id),
        fn () => app(SaveLoan::class)->handle([], $loan->id), fn () => app(ChangeLoanPlan::class)->handle((string) Str::uuid(), $loan->id, []),
    ] as $attempt) {
        expect($attempt)->toThrow(AuthorizationException::class);
    }
});
