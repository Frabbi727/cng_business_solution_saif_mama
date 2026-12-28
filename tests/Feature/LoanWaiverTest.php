<?php

use App\Actions\Lending\CorrectLending;
use App\Actions\Lending\CorrectLendingCollection;
use App\Actions\Lending\ReceiveLending;
use App\Actions\Loans\CorrectLoanEntry;
use App\Enums\LendingState;
use App\Enums\LoanEntryType;
use App\Enums\LoanState;
use App\Enums\Report;
use App\Livewire\Loans\BorrowerPage;
use App\Livewire\Loans\EditLendingCollectionPage;
use App\Livewire\Loans\EditLoanEntryPage;
use App\Livewire\Loans\LendingWaivePage;
use App\Livewire\Loans\LoanEntryPage;
use App\Livewire\Loans\LoanPage;
use App\Models\Borrower;
use App\Models\JournalLine;
use App\Models\Lending;
use App\Models\LendingCollection;
use App\Models\Loan;
use App\Models\MoneyAccount;
use App\Models\User;
use App\Services\AccountsChecker;
use App\Services\LendingCalculator;
use App\Services\LoanCalculator;
use App\Services\ReportService;
use App\Services\ReportTables;
use Carbon\CarbonImmutable;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;

/** The rest of a loan or a lending that is let go: no money moves. */
beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-20 11:00', 'Asia/Dhaka'));
    $this->actingAs(User::factory()->owner()->create());
    $this->cash = MoneyAccount::query()->orderBy('id')->firstOrFail();
    $this->profit = fn (): string => app(ReportService::class)->profit(today()->subYears(3)->toImmutable(), today()->toImmutable())['total'];
    $this->details = fn (Loan $loan): array => app(LoanCalculator::class)->details(Loan::query()->findOrFail($loan->id));
    $this->sums = fn (Lending $lending): array => app(LendingCalculator::class)->sums([$lending->id])[$lending->id];
    $this->waive = fn (Lending $lending, string $amount, array $data = []): LendingCollection => app(ReceiveLending::class)
        ->handle((string) Str::uuid(), ['lending_id' => (string) $lending->id, 'amount' => $amount, 'date' => today()->toDateString(), 'note' => '', ...$data], isWaived: true);
    $this->booked = fn (string $code): string => (string) JournalLine::query()->whereRelation('account', 'code', $code)->selectRaw('coalesce(sum(debit - credit), 0)::text as total')->value('total');
    $this->table = fn (Report $report) => app(ReportTables::class)->make($report, today()->startOfMonth()->toImmutable(), today()->toImmutable());
});

afterEach(function () {
    expect(app(AccountsChecker::class)->run())->toBe([]);
});

it('settles a lending for less: the rest is a loss and no money moves', function () {
    $lending = lendMoney(Borrower::factory()->create(), '10000', ['interest_type' => 'fixed', 'interest_value' => '500', 'return_date' => '2026-12-21']);
    receiveLending($lending, '8000', '8000', '0');
    $cash = $this->cash->balance();
    ($this->waive)($lending, '2000');
    $this->travelTo(CarbonImmutable::parse('2027-01-05 11:00', 'Asia/Dhaka'));

    expect($this->cash->balance())->toBe($cash)->and(($this->profit)())->toBe('-2000.00')
        ->and(($this->booked)('1400'))->toBe('0.00')->and(($this->booked)('6900'))->toBe('2000.00')
        ->and(($this->sums)($lending))->toBe(['back' => '8000.00', 'interest' => '0.00', 'waived' => '2000.00', 'left' => '0.00', 'interest_left' => '0.00'])
        ->and(app(LendingCalculator::class)->state($lending, ($this->sums)($lending)))->toBe(LendingState::Waived)
        ->and(app(LendingCalculator::class)->dueBack())->toHaveCount(0);
});

it('settles a loan for less: the rest is other income and no money moves', function () {
    $loan = addLoan('50000', ['installments' => '5', 'installment_amount' => '10000', 'first_due_date' => '2026-12-20']);
    loanEntry(LoanEntryType::Repaid, $loan, '48000');
    $cash = $this->cash->balance();
    loanEntry(LoanEntryType::Waived, $loan, '2000');

    expect($this->cash->balance())->toBe($cash)->and(($this->profit)())->toBe('2000.00')
        ->and(($this->booked)('2300'))->toBe('0.00')->and(($this->booked)('4200'))->toBe('-2000.00')
        ->and(($this->details)($loan))->toMatchArray(['state' => LoanState::Completed, 'owed' => '0.00', 'repaid' => '48000.00', 'waived' => '2000.00', 'interest' => '0.00', 'next' => null, 'overdue' => '0.00']);
});

it('lets go of a part, and the plan says it no longer fits', function () {
    $loan = addLoan('50000', ['installments' => '5', 'installment_amount' => '10000', 'first_due_date' => '2026-12-25']);
    loanEntry(LoanEntryType::Waived, $loan, '20000');
    expect(($this->details)($loan))->toMatchArray(['owed' => '30000.00', 'fits' => false, 'left_count' => 5]);

    $lending = lendMoney(Borrower::factory()->create(), '1000');
    ($this->waive)($lending, '300');
    expect(($this->sums)($lending))->toMatchArray(['back' => '0.00', 'waived' => '300.00', 'left' => '700.00']);
});

it('refuses to let go of more than is left, or before it began', function () {
    $lending = lendMoney(Borrower::factory()->create(), '1000');
    $loan = addLoan('1000');
    receiveLending($lending, '600', '600', '0');
    loanEntry(LoanEntryType::Repaid, $loan, '600');

    expect(fn () => ($this->waive)($lending, '400.01'))->toThrow(ValidationException::class)
        ->and(fn () => ($this->waive)($lending, '100', ['date' => '2026-12-19']))->toThrow(ValidationException::class)
        ->and(fn () => loanEntry(LoanEntryType::Waived, $loan, '400.01'))->toThrow(ValidationException::class)
        ->and(fn () => loanEntry(LoanEntryType::Waived, $loan, '100', ['date' => '2026-12-19']))->toThrow(ValidationException::class);
});

it('corrects and deletes what was let go, and the money is owed again', function () {
    $lending = lendMoney(Borrower::factory()->create(), '1000');
    $let = ($this->waive)($lending, '1000');
    Livewire::test(EditLendingCollectionPage::class, ['lendingCollection' => $let])->assertDontSeeHtml('form.lines.0.money_account_id')->assertDontSeeHtml('form.principal')
        ->set('form.amount', '900')->set('form.reason', 'ভুল')->call('previewChange')->assertHasNoErrors()->confirmPreviewNow()->assertHasNoErrors();
    expect($let->fresh()->only(['amount', 'principal', 'interest', 'is_waived']))->toBe(['amount' => '900.00', 'principal' => '900.00', 'interest' => '0.00', 'is_waived' => true])->and(($this->sums)($lending)['left'])->toBe('100.00');
    expect(fn () => correctDocument(CorrectLending::class, $lending, null))->toThrow(ValidationException::class);
    correctDocument(CorrectLendingCollection::class, $let->fresh(), null);

    $loan = addLoan('1000');
    $entry = loanEntry(LoanEntryType::Waived, $loan, '1000');
    Livewire::test(EditLoanEntryPage::class, ['loanEntry' => $entry])->assertDontSeeHtml('form.lines.0.money_account_id')->set('form.amount', '900')->set('form.reason', 'ভুল')->call('previewChange')->confirmPreviewNow()->assertHasNoErrors();
    correctDocument(CorrectLoanEntry::class, $entry->fresh(), null);

    expect(($this->sums)($lending)['left'])->toBe('1000.00')->and(($this->details)($loan)['owed'])->toBe('1000.00')->and(($this->profit)())->toBe('0.00');
});

it('lets go from the page after showing the whole entry', function () {
    $borrower = Borrower::factory()->create();
    $lending = lendMoney($borrower, '1000');
    receiveLending($lending, '800', '800', '0');
    $page = Livewire::test(LendingWaivePage::class, ['lending' => $lending])->assertSet('form.amount', '200.00')->assertDontSeeHtml('money_account_id')->call('save')->assertHasNoErrors();

    expect(array_column($page->get('confirmReview')['sums'], 'value', 'label'))->toBe([__('loans.waived') => '৳200', __('loans.owes_now', ['name' => $borrower->name]) => '৳200', __('loans.owes_after', ['name' => $borrower->name]) => '৳0'])
        ->and($page->get('confirmReview')['route'] ?? null)->toBeNull()->and(LendingCollection::query()->count())->toBe(1);
    $page->confirmNow()->assertRedirect(route('loans.lent.borrowers.show', $borrower));
    Livewire::test(BorrowerPage::class, ['borrower' => $borrower])->assertSee(__('loans.waived'))->assertSee('৳200')->assertDontSee(route('loans.lent.lendings.waive', $lending));

    $loan = addLoan('1000', ['kind' => 'cc']);
    Livewire::test(LoanPage::class, ['loan' => $loan])->assertSee(route('loans.taken.waive', $loan));
    $page = Livewire::test(LoanEntryPage::class, ['loan' => $loan->fresh(), 'type' => LoanEntryType::Waived])->assertSet('form.amount', '1000.00')->call('save');
    expect(array_column($page->get('confirmReview')['sums'], 'value', 'label'))->toBe([__('loans.waived') => '৳1,000', __('loans.owed_now') => '৳1,000', __('loans.owed_after') => '৳0'])->and($page->get('confirmReview')['route'] ?? null)->toBeNull();
    $page->confirmNow()->assertHasNoErrors();
    Livewire::test(LoanPage::class, ['loan' => $loan->fresh()])->assertSee(__('loans.waived'))->assertDontSee(route('loans.taken.waive', $loan));
});

it('saves a double tap once, and refuses a repeat the owner has not seen', function () {
    $lending = lendMoney(Borrower::factory()->create(), '1000');
    $form = ['lending_id' => (string) $lending->id, 'amount' => '100', 'date' => today()->toDateString(), 'note' => ''];
    $let = fn (string $id) => app(ReceiveLending::class)->handle($id, $form, [], true);
    // Money that came back with the same amount is not a repeat of letting go.
    receiveLending($lending, '100', '100', '0');
    $first = $let($id = (string) Str::uuid());

    expect($let($id)->id)->toBe($first->id)->and(fn () => $let((string) Str::uuid()))->toThrow(ValidationException::class);
});

it('never shows what was let go as money received or paid in the reports', function () {
    $lending = lendMoney(Borrower::factory()->create(), '1000');
    ($this->waive)($lending, '300');
    $loan = addLoan('1000');
    loanEntry(LoanEntryType::Waived, $loan, '400');

    expect(($this->table)(Report::MoneyBack)->rows)->toBe([])->and(($this->table)(Report::LoanPayments)->rows)->toBe([])
        ->and(($this->table)(Report::MoneyLent)->totals)->toMatchArray(['lent' => '1000.00', 'back' => '0.00', 'waived' => '300.00', 'left' => '700.00'])
        ->and(($this->table)(Report::LoansOwed)->totals)->toMatchArray(['taken' => '1000.00', 'repaid' => '0.00', 'waived' => '400.00', 'owed' => '600.00'])
        ->and(($this->table)(Report::Profit)->totals)->toBe(['amount' => '100.00']);
});

it('keeps a salesman from letting anything go', function () {
    $pages = [route('loans.lent.lendings.waive', lendMoney(Borrower::factory()->create(), '1000')), route('loans.taken.waive', addLoan('1000'))];

    foreach ($pages as $page) {
        $this->get($page)->assertOk();
    }
    $this->actingAs(User::factory()->salesman()->create());

    foreach ($pages as $page) {
        $this->get($page)->assertForbidden();
    }
    $this->actingAs(User::factory()->owner()->create());
});
