<?php

use App\Actions\Loans\CorrectLoanEntry;
use App\Enums\LoanEntryType;
use App\Enums\Report;
use App\Livewire\Home;
use App\Livewire\Loans\AddLoanPage;
use App\Livewire\Loans\EditLoanEntryPage;
use App\Livewire\Loans\EditLoanPage;
use App\Livewire\Loans\LoanEntryPage;
use App\Livewire\Loans\LoanPage;
use App\Livewire\Loans\LoanPlanPage;
use App\Livewire\Loans\LoansPage;
use App\Livewire\Money\StatementPage;
use App\Livewire\Reports\ReportPage;
use App\Models\Account;
use App\Models\Loan;
use App\Models\LoanEntry;
use App\Models\MoneyAccount;
use App\Models\User;
use App\Services\ReportTables;
use Carbon\CarbonImmutable;
use Livewire\Livewire;

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-20 11:00', 'Asia/Dhaka'));
    $this->actingAs(User::factory()->owner()->create());
    $this->cash = MoneyAccount::query()->orderBy('id')->firstOrFail();
    $this->plan = ['installments' => '10', 'installment_amount' => '11000', 'every_months' => '1', 'first_due_date' => '2026-12-25'];
    $this->sums = fn ($page): array => array_column($page->get('confirmReview')['sums'], 'value', 'label');
});

it('adds a loan with its money and installments after showing the whole entry', function () {
    $page = Livewire::test(AddLoanPage::class)->set('form.name', 'BRAC term')->set('form.lender', 'BRAC Bank')->set('form.amount', '100000')
        ->set('form.installments', '10')->set('form.installment_amount', '11000')->set('form.first_due_date', '2027-01-05')->call('save')->assertHasNoErrors();

    expect($page->get('confirmReview')['route'])->toBe(['from' => 'BRAC Bank', 'to' => $this->cash->name, 'amount' => '৳1,00,000'])
        ->and(($this->sums)($page))->toMatchArray([__('loans.owed_after') => '৳1,00,000', __('loans.plan_interest') => '৳10,000', __('money.account_after', ['name' => $this->cash->name]) => '৳1,00,000'])
        ->and(Loan::query()->count())->toBe(0);
    $page->confirmNow()->assertHasNoErrors()->assertRedirect(route('loans.taken.show', Loan::query()->sole()));
});

it('asks what is still owed on a loan that is already running, and nothing about installments of a CC', function () {
    Livewire::test(AddLoanPage::class)->assertSeeHtml('form.installments')->assertDontSeeHtml('form.owed_on')->assertDontSeeHtml('form.end_date')
        ->set('form.already_running', '1')->assertSeeHtml('form.owed_on')->assertDontSeeHtml('form.lines.0.money_account_id')
        ->set('form.kind', 'cc')->assertDontSeeHtml('form.installments')->assertSeeHtml('form.end_date')
        ->set('form.name', 'City CC')->set('form.lender', 'City Bank')->set('form.date', '2025-01-01')->set('form.amount', '300000')->call('save')->confirmNow()->assertHasNoErrors();

    expect($this->cash->balance())->toBe('0.00');
    Livewire::test(LoanPage::class, ['loan' => Loan::query()->sole()])->assertSee('৳3,00,000')->assertSee(__('loans.was_running'));
});

it('fills in the next installment and its split, and keeps the parts equal to the amount', function () {
    $loan = addLoan('100000', $this->plan);
    $page = Livewire::test(LoanEntryPage::class, ['loan' => $loan->fresh(), 'type' => LoanEntryType::Repaid])
        ->assertSet('form.amount', '11000.00')->assertSet('form.principal', '10000.00')->assertSet('form.interest', '1000.00')
        ->set('form.interest', '1200')->assertSet('form.principal', '9800.00')
        ->set('form.date', '2026-12-20')->assertSet('form.interest', '1200')
        ->call('save')->assertHasNoErrors();

    expect($page->get('confirmReview')['route'])->toBe(['from' => $this->cash->name, 'to' => 'BRAC Bank', 'amount' => '৳11,000'])
        ->and(($this->sums)($page))->toMatchArray([
            __('loans.loan_principal') => '৳9,800', __('loans.interest') => '৳1,200', __('loans.owed_now') => '৳1,00,000', __('loans.owed_after') => '৳90,200',
            __('money.account_after', ['name' => $this->cash->name]) => '৳89,000',
        ]);
    $page->confirmNow()->assertHasNoErrors()->assertRedirect(route('loans.taken.show', $loan));
    expect($loan->entries()->where('type', 'repaid')->sole()->only(['principal', 'interest']))->toBe(['principal' => '9800.00', 'interest' => '1200.00']);
});

it('leaves the interest to the owner when there is no plan, and suggests none when the bank added it', function () {
    $loan = addLoan('1000');
    Livewire::test(LoanEntryPage::class, ['loan' => $loan->fresh(), 'type' => LoanEntryType::Repaid])->set('form.amount', '100')->assertSet('form.interest', '')->call('save')->assertHasErrors('form.interest')
        ->set('form.interest', '10')->assertSet('form.principal', '90.00')->set('form.amount', '200')->assertSet('form.interest', '10')->assertSet('form.principal', '190.00');

    loanEntry(LoanEntryType::Interest, $loan, '50');
    Livewire::test(LoanEntryPage::class, ['loan' => $loan->fresh(), 'type' => LoanEntryType::Repaid])->assertSee(__('loans.interest_is_in'))->set('form.amount', '100')->assertSet('form.interest', '0.00')->assertSet('form.principal', '100.00');
});

it('fills in no more than is owed, and refuses more before the review', function () {
    $loan = addLoan('10000', ['installments' => '2', 'installment_amount' => '5500', 'first_due_date' => '2026-12-25']);
    loanEntry(LoanEntryType::Interest, $loan, '100');
    loanEntry(LoanEntryType::Repaid, $loan, '5500');
    $this->travelTo(CarbonImmutable::parse('2026-12-26 11:00', 'Asia/Dhaka'));

    Livewire::test(LoanEntryPage::class, ['loan' => $loan->fresh(), 'type' => LoanEntryType::Repaid])
        ->assertSet('form.amount', '5100.00')->assertSet('form.principal', '4600.00')->assertSet('form.interest', '500.00')
        ->set('form.amount', '5000')->set('form.principal', '5000')->call('save')->assertHasErrors('form.principal')->assertSet('confirmReview', null);
});

it('keeps suggesting the interest of the installments after one bank charge', function () {
    $loan = addLoan('100000', $this->plan);
    loanEntry(LoanEntryType::Interest, $loan, '500');

    Livewire::test(LoanEntryPage::class, ['loan' => $loan->fresh(), 'type' => LoanEntryType::Repaid])->assertDontSee(__('loans.interest_is_in'))->assertSee(__('loans.loan_split_hint'))
        ->assertSet('form.amount', '11000.00')->assertSet('form.principal', '10000.00')->assertSet('form.interest', '1000.00');
});

it('shows a last installment that is not like the others before saving', function () {
    $page = Livewire::test(AddLoanPage::class)->set('form.name', 'BRAC term')->set('form.lender', 'BRAC Bank')->set('form.amount', '100000')->set('form.interest_rate', '12')
        ->set('form.installments', '12')->set('form.installment_amount', '1010')->set('form.first_due_date', '2027-01-20')->call('save')->assertHasNoErrors();

    expect(array_column($page->get('confirmReview')['facts'], 'value', 'label'))->toHaveKey(__('loans.last_installment'), '৳1,00,883.16');
});

it('takes more money and adds interest, and warns past the limit and about a repeat', function () {
    $loan = addLoan('1000', ['kind' => 'cc', 'approved_amount' => '1500']);
    $page = Livewire::test(LoanEntryPage::class, ['loan' => $loan->fresh(), 'type' => LoanEntryType::Taken])->set('form.amount', '600')->call('save');
    expect($page->get('confirmReview')['warnings'])->toBe([__('loans.over_limit', ['amount' => '৳1,500'])]);
    $page->confirmNow()->assertHasNoErrors();

    $page = Livewire::test(LoanEntryPage::class, ['loan' => $loan->fresh(), 'type' => LoanEntryType::Interest])->assertDontSeeHtml('form.lines.0.money_account_id')->set('form.amount', '40')->call('save');
    expect(($this->sums)($page))->toBe([__('loans.owed_now') => '৳1,600', __('loans.owed_after') => '৳1,640']);
    $page->confirmNow()->assertHasNoErrors();

    $page = Livewire::test(LoanEntryPage::class, ['loan' => $loan->fresh(), 'type' => LoanEntryType::Interest])->set('form.amount', '40')->call('save');
    expect($page->get('confirmReview')['warnings'][0])->toContain('৳40');
});

it('shows the loan to pay first on top, with sums of all', function () {
    addLoan('100000', [...$this->plan, 'name' => 'Later one', 'first_due_date' => '2027-01-15']);
    addLoan('100000', [...$this->plan, 'name' => 'First one', 'every_months' => '3']);
    $done = addLoan('500', ['name' => 'Old one']);
    loanEntry(LoanEntryType::Repaid, $done, '500');

    $page = Livewire::test(LoansPage::class)->assertSeeInOrder(['First one', 'Later one', 'Old one']);
    expect($page->viewData('totals'))->toBe(['owed' => '200000.00', 'monthly' => '14666.67', 'overdue' => '0.00'])->and($page->viewData('completed'))->toHaveCount(1);
});

it('shows the schedule, what happened and the older plan of a loan', function () {
    $loan = addLoan('100000', $this->plan);
    $payment = loanEntry(LoanEntryType::Repaid, $loan, '61000', ['principal' => '60000', 'interest' => '1000']);
    loanEntry(LoanEntryType::Taken, $loan, '20000');
    Livewire::test(LoanPage::class, ['loan' => $loan->fresh()])->assertSee(__('loans.plan_does_not_fit'))->assertSee('৳60,000')->assertSee($payment->correctionUrl());

    $page = Livewire::test(LoanPlanPage::class, ['loan' => $loan->fresh()])->set('form.installments', '6')->set('form.installment_amount', '10500')->set('form.first_due_date', '2027-01-25')->call('save')->assertHasNoErrors();
    expect(($this->sums)($page))->toMatchArray([__('loans.owed_now') => '৳60,000', __('loans.plan_interest') => '৳3,000']);
    $page->confirmNow()->assertRedirect(route('loans.taken.show', $loan));
    Livewire::test(LoanPage::class, ['loan' => $loan->fresh()])->assertDontSee(__('loans.plan_does_not_fit'))->assertSee(__('loans.older_plans'))->assertSee('25/01/2027');
});

it('corrects an entry from its page, and marks a deleted one', function (LoanEntryType $type) {
    $loan = addLoan('1000');
    $entry = loanEntry($type, $loan, '100');
    Livewire::test(EditLoanEntryPage::class, ['loanEntry' => $entry])->set('form.amount', '150')->set('form.reason', 'ভুল')->call('previewChange')->assertHasNoErrors()->confirmPreviewNow()->assertHasNoErrors();
    expect($entry->fresh()->amount)->toBe('150.00');
    Livewire::test(EditLoanEntryPage::class, ['loanEntry' => $entry])->set('form.reason', 'ভুল')->call('previewDelete')->confirmPreviewNow()->assertHasNoErrors();
    Livewire::test(LoanPage::class, ['loan' => $loan->fresh()])->assertSee(__('parts.deleted'));
})->with([[LoanEntryType::Taken], [LoanEntryType::Repaid], [LoanEntryType::Interest]]);

it('changes the details, closes a CC and deletes an empty loan', function () {
    $loan = addLoan('1000', ['kind' => 'cc']);
    Livewire::test(EditLoanPage::class, ['loan' => $loan->fresh()])->assertSet('form.lender', 'BRAC Bank')->set('form.name', 'New name')->call('save')->confirmNow()->assertHasNoErrors()->assertRedirect(route('loans.taken.show', $loan));
    Livewire::test(LoanPage::class, ['loan' => $loan->fresh()])->assertSee('New name')->call('askToClose')->confirmNow()->assertHasErrors('item');

    loanEntry(LoanEntryType::Repaid, $loan, '1000');
    Livewire::test(LoanPage::class, ['loan' => $loan->fresh()])->call('askToClose')->confirmNow()->assertHasNoErrors()->assertSee(__('loans.open_again'))->call('askToClose')->confirmNow()->assertHasNoErrors();
    expect($loan->fresh()->closed_at)->toBeNull();
    Livewire::test(LoanPage::class, ['loan' => $loan->fresh()])->call('askToDelete')->confirmNow()->assertHasErrors('item');

    foreach ($loan->entries()->orderByDesc('id')->get() as $entry) {
        correctDocument(CorrectLoanEntry::class, $entry, null);
    }
    Livewire::test(LoanPage::class, ['loan' => $loan->fresh()])->call('askToDelete')->confirmNow()->assertRedirect(route('loans.taken'));
    $this->get(route('loans.taken.show', $loan))->assertNotFound();
    $this->get(LoanEntry::query()->firstOrFail()->correctionUrl())->assertOk();
});

it('reports what is owed, what was paid and the interest', function () {
    $loan = addLoan('100000', [...$this->plan, 'date' => '2026-12-01', 'first_due_date' => '2026-12-10', 'name' => 'BRAC term']);
    loanEntry(LoanEntryType::Repaid, $loan, '5000', ['principal' => '4000', 'interest' => '1000']);
    loanEntry(LoanEntryType::Interest, $loan, '300');
    $report = fn (Report $report, ?int $account = null) => app(ReportTables::class)->make($report, today()->startOfMonth()->toImmutable(), today()->toImmutable(), $account);

    expect($report(Report::LoansOwed)->totals)->toBe(['taken' => '100000.00', 'repaid' => '4000.00', 'waived' => '0.00', 'overdue' => '6000.00', 'owed' => '96300.00'])
        ->and($report(Report::LoanPayments)->totals)->toBe(['principal' => '4000.00', 'interest' => '1000.00', 'total' => '5000.00'])
        ->and($report(Report::LoanInterest)->totals)->toBe(['paid' => '1000.00', 'added' => '300.00', 'total' => '1300.00'])
        ->and($report(Report::Profit)->totals)->toBe(['amount' => '-1300.00'])
        ->and($report(Report::Expenses)->totals['total'])->toBe('1300.00')
        ->and(collect($report(Report::BalanceSheet)->rows)->firstWhere('name', __('accounts.2300'))['amount'])->toBe('96300.00');

    $trial = $report(Report::TrialBalance);
    expect($trial->totals['closing_debit'])->toBe($trial->totals['closing_credit']);

    foreach ([Report::LoansOwed, Report::LoanPayments, Report::LoanInterest] as $case) {
        Livewire::test(ReportPage::class, ['report' => $case])->assertOk()->assertSee('BRAC term');
        $this->get(route('print.reports', ['report' => $case->value, 'from' => '2026-12-01', 'to' => '2026-12-20']))->assertOk();
    }
});

it('shows the journal of one account', function () {
    loanEntry(LoanEntryType::Repaid, addLoan('1000'), '110', ['principal' => '100', 'interest' => '10']);
    $loans = Account::query()->where('code', '2300')->sole();

    $page = Livewire::test(ReportPage::class, ['report' => Report::Journal])->assertSeeHtml('wire:model.live="account"')->set('account', (string) $loans->id);
    expect($page->viewData('table')->totals)->toBe(['debit' => '100.00', 'credit' => '1000.00'])->and($page->viewData('rows'))->toHaveCount(2);
    $address = ['report' => 'journal', 'from' => '2026-12-01', 'to' => '2026-12-20', 'account' => $loans->id];
    $page->assertSee('account='.$loans->id);
    $this->get(route('print.reports', $address))->assertOk()->assertSee('1,000')->assertDontSee(__('accounts.6930'));
    $this->get(route('export.reports', $address))->assertOk();
    Livewire::test(ReportPage::class, ['report' => Report::Cash])->assertDontSeeHtml('wire:model.live="account"');
});

it('shows loans on Home and in the account, only when there are any', function () {
    Livewire::test(Home::class)->assertDontSee(__('loans.we_owe'));
    addLoan('100000', [...$this->plan, 'date' => '2026-12-01', 'first_due_date' => '2026-12-20']);
    addLoan('5000', [...$this->plan, 'installments' => '1', 'installment_amount' => '', 'first_due_date' => '2026-12-21']);
    Livewire::test(Home::class)->assertSee(__('loans.we_owe'))->assertSee('৳1,05,000')->assertSeeHtml('id="todo-loan"')->assertViewHas('loansDue', fn ($due) => $due->count() === 1);
    Livewire::test(StatementPage::class, ['moneyAccount' => $this->cash])->assertSee(__('enums.loan_entry_type.taken'));
});

it('keeps a salesman out of every page', function () {
    $loan = addLoan('1000');
    $pages = [
        route('loans.taken'), route('loans.taken.new'), $loan->entries()->sole()->correctionUrl(),
        ...array_map(fn (string $page): string => route("loans.taken.{$page}", $loan), ['show', 'edit', 'plan', 'pay', 'take', 'interest']),
    ];

    foreach ($pages as $page) {
        $this->get($page)->assertOk();
    }

    $this->actingAs(User::factory()->salesman()->create());

    foreach ($pages as $page) {
        $this->get($page)->assertForbidden();
    }
    $this->get(route('home'))->assertOk()->assertDontSee(__('loans.we_owe'))->assertDontSee(route('loans.taken'));
});
