<?php

use App\Enums\Report;
use App\Livewire\Home;
use App\Livewire\Loans\BorrowerFormPage;
use App\Livewire\Loans\BorrowerPage;
use App\Livewire\Loans\EditLendingCollectionPage;
use App\Livewire\Loans\EditLendingPage;
use App\Livewire\Loans\LendPage;
use App\Livewire\Loans\LentPage;
use App\Livewire\Loans\MoneyBackPage;
use App\Livewire\Money\StatementPage;
use App\Livewire\Reports\ReportPage;
use App\Models\Borrower;
use App\Models\Lending;
use App\Models\LendingCollection;
use App\Models\MoneyAccount;
use App\Models\User;
use App\Services\AccountsChecker;
use App\Services\ReportTables;
use Carbon\CarbonImmutable;
use Livewire\Livewire;

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-20 11:00', 'Asia/Dhaka'));
    $this->actingAs(User::factory()->owner()->create());
    $this->cash = MoneyAccount::query()->orderBy('id')->firstOrFail();
    recordMoney('owner_in', '100000', ['date' => '2026-11-01']);
    $this->rahim = Borrower::factory()->create(['name' => 'Rahim', 'phone' => '01711000001']);
});

it('lends to a new borrower after showing the whole entry', function () {
    $page = Livewire::test(LendPage::class)->set('borrowerSearch', 'Kar')->call('startBorrower')->assertSet('form.new_borrower.name', 'Kar')
        ->set('form.new_borrower.name', 'Karim')->set('form.amount', '50000')->set('form.interest_type', 'percent')->set('form.interest_value', '10')->assertSee('৳5,000')
        ->set('form.return_date', '2027-01-15')->call('save')->assertHasNoErrors();

    expect($page->get('confirmReview')['route'])->toBe(['from' => $this->cash->name, 'to' => 'Karim', 'amount' => '৳50,000'])
        ->and(array_column($page->get('confirmReview')['sums'], 'value', 'label'))->toMatchArray([
            __('loans.interest_agreed') => '৳5,000', __('loans.owes_after', ['name' => 'Karim']) => '৳50,000', __('money.account_after', ['name' => $this->cash->name]) => '৳50,000',
        ])->and(Lending::query()->count())->toBe(0);

    $page->confirmNow()->assertHasNoErrors()->assertRedirect(route('loans.lent.borrowers.show', Lending::query()->sole()->borrower_id));
    expect($this->cash->balance())->toBe('50000.00');
});

it('finds a borrower instead of making a second one', function () {
    $page = Livewire::test(LendPage::class)->set('borrowerSearch', 'rah')->assertSee('01711000001')->call('chooseBorrower', $this->rahim->id)->assertSet('form.borrower_id', (string) $this->rahim->id);
    $page->call('changeBorrower')->call('startBorrower')->set('form.new_borrower.name', 'rahim')->set('form.amount', '10')->call('save');

    expect($page->get('confirmReview')['warnings'])->toBe([__('loans.name_exists', ['name' => 'Rahim'])]);
});

it('asks for no account when the money was lent before', function () {
    $page = Livewire::test(LendPage::class, ['borrower' => (string) $this->rahim->id])->assertSeeHtml('form.lines.0.money_account_id')
        ->set('form.already_running', '1')->assertDontSeeHtml('form.lines.0.money_account_id')->set('form.amount', '700')->call('save')->confirmNow()->assertHasNoErrors();
    expect(Lending::query()->sole()->already_running)->toBeTrue()->and($this->cash->balance())->toBe('100000.00');
});

it('suggests the split, and keeps both parts equal to the amount', function () {
    $lending = lendMoney($this->rahim, '50000', ['interest_type' => 'fixed', 'interest_value' => '5000']);
    $page = Livewire::test(MoneyBackPage::class, ['lending' => (string) $lending->id])->set('form.amount', '২২০০০')
        ->assertSet('form.principal', '20000.00')->assertSet('form.interest', '2000.00')
        ->set('form.interest', '3000')->assertSet('form.principal', '19000.00')
        ->set('form.principal', '21000')->assertSet('form.interest', '1000.00')
        ->set('form.interest', '99999')->assertSet('form.principal', '21000')
        ->set('form.interest', '2000')->assertSet('form.principal', '20000.00')->call('save')->assertHasNoErrors();

    expect(array_column($page->get('confirmReview')['sums'], 'value', 'label'))->toMatchArray([
        __('loans.principal') => '৳20,000', __('loans.interest') => '৳2,000', __('loans.owes_now', ['name' => 'Rahim']) => '৳50,000',
        __('loans.owes_after', ['name' => 'Rahim']) => '৳30,000', __('money.account_after', ['name' => $this->cash->name]) => '৳72,000',
    ]);
    $page->confirmNow()->assertHasNoErrors()->assertRedirect(route('loans.lent.borrowers.show', $this->rahim));
    expect(LendingCollection::query()->sole()->only(['principal', 'interest']))->toBe(['principal' => '20000.00', 'interest' => '2000.00']);
});

it('warns about the same payment on the same day, and saves when the owner agrees', function () {
    $lending = lendMoney($this->rahim, '1000');
    receiveLending($lending, '100', '100', '0');
    $page = Livewire::test(MoneyBackPage::class, ['lending' => (string) $lending->id])->set('form.amount', '100')->call('save');

    expect($page->get('confirmReview')['warnings'])->toHaveCount(1)->and($page->get('confirmReview')['warnings'][0])->toContain('৳100');
    $page->confirmNow()->assertHasNoErrors();
    expect(LendingCollection::query()->count())->toBe(2);
});

it('chooses the lending when a borrower has only one open', function () {
    $lending = lendMoney($this->rahim, '1000');
    Livewire::test(MoneyBackPage::class, ['borrower' => (string) $this->rahim->id])->assertSet('form.lending_id', (string) $lending->id);
    lendMoney($this->rahim, '500');
    Livewire::test(MoneyBackPage::class, ['borrower' => (string) $this->rahim->id])->assertSet('form.lending_id', '');
});

it('puts overdue borrowers first and adds up what is out', function () {
    $late = Borrower::factory()->create(['name' => 'Zahid']);
    lendMoney($this->rahim, '1000', ['return_date' => '2027-01-15']);
    lendMoney($late, '500', ['date' => '2026-12-01', 'return_date' => '2026-12-19']);
    receiveLending(lendMoney($this->rahim, '300'), '300', '300', '0');

    $page = Livewire::test(LentPage::class)->assertSeeInOrder(['Zahid', 'Rahim']);
    expect($page->viewData('totals'))->toMatchArray(['lent' => '1800.00', 'back' => '300.00', 'left' => '1500.00', 'overdue' => '500.00']);
    $page->set('search', 'rah')->assertSee('Rahim')->assertDontSee('Zahid');
});

it('shows every lending and payment of a borrower, also deleted ones marked as deleted', function () {
    $lending = lendMoney($this->rahim, '1000', ['description' => 'Shop rent']);
    $back = receiveLending($lending, '400', '400', '0');
    Livewire::test(BorrowerPage::class, ['borrower' => $this->rahim])->assertSee('Shop rent')->assertSee('৳600')->assertSee($back->correctionUrl());

    Livewire::test(EditLendingCollectionPage::class, ['lendingCollection' => $back])->set('form.reason', 'ভুল')->call('previewDelete')->confirmPreviewNow()->assertHasNoErrors();
    Livewire::test(BorrowerPage::class, ['borrower' => $this->rahim])->assertSee(__('parts.deleted'));
    expect(app(AccountsChecker::class)->run())->toBe([]);
});

it('corrects from the pages', function () {
    $lending = lendMoney($this->rahim, '1000');
    Livewire::test(EditLendingPage::class, ['lending' => $lending])->set('form.amount', '1200')->set('form.reason', 'ভুল')->call('previewChange')->assertHasNoErrors()->confirmPreviewNow()->assertHasNoErrors();
    $back = receiveLending($lending, '100', '100', '0');
    Livewire::test(EditLendingCollectionPage::class, ['lendingCollection' => $back])->set('form.amount', '150')->assertSet('form.principal', '150.00')->set('form.reason', 'ভুল')->call('previewChange')->assertHasNoErrors()->confirmPreviewNow()->assertHasNoErrors();

    expect($this->cash->balance())->toBe('98950.00');
});

it('changes a borrower, and deletes one only while nothing was lent', function () {
    Livewire::test(BorrowerFormPage::class, ['borrower' => $this->rahim])->set('form.name', 'Rahim Mia')->call('save')->confirmNow()->assertHasNoErrors()->assertRedirect(route('loans.lent.borrowers.show', $this->rahim));
    lendMoney($this->rahim, '10');
    Livewire::test(BorrowerPage::class, ['borrower' => $this->rahim->fresh()])->assertSee('Rahim Mia')->assertDontSeeHtml('askToDelete')->call('askToDelete')->confirmNow()->assertHasErrors('item');
    Livewire::test(BorrowerPage::class, ['borrower' => Borrower::factory()->create()])->assertSeeHtml('askToDelete')->call('askToDelete')->confirmNow()->assertRedirect(route('loans.lent'));
    expect(Borrower::query()->count())->toBe(1);
});

it('reports what is out, what came back and the interest', function () {
    $lending = lendMoney($this->rahim, '50000', ['date' => '2026-12-01', 'return_date' => '2026-12-10', 'interest_type' => 'fixed', 'interest_value' => '5000']);
    receiveLending($lending, '22000', '20000', '2000');
    $report = fn (Report $report) => app(ReportTables::class)->make($report, today()->startOfMonth()->toImmutable(), today()->toImmutable());

    expect($report(Report::MoneyLent)->totals)->toBe(['lent' => '50000.00', 'back' => '20000.00', 'waived' => '0.00', 'overdue' => '30000.00', 'left' => '30000.00'])
        ->and($report(Report::MoneyBack)->totals)->toBe(['principal' => '20000.00', 'interest' => '2000.00', 'total' => '22000.00'])
        ->and($report(Report::LendingInterest)->totals)->toBe(['interest' => '2000.00'])
        ->and($report(Report::LendingInterest)->rows)->toHaveCount(1)
        ->and($report(Report::Profit)->totals)->toBe(['amount' => '2000.00']);

    $trial = $report(Report::TrialBalance);
    expect($trial->totals['closing_debit'])->toBe($trial->totals['closing_credit'])
        ->and(collect($report(Report::BalanceSheet)->rows)->firstWhere('name', __('accounts.1400'))['amount'])->toBe('30000.00');

    foreach ([Report::MoneyLent, Report::MoneyBack, Report::LendingInterest, Report::Journal] as $case) {
        Livewire::test(ReportPage::class, ['report' => $case])->assertOk()->assertSee($case === Report::Journal ? __('enums.item_type.lending_collection') : 'Rahim');
        $this->get(route('print.reports', ['report' => $case->value, 'from' => '2026-12-01', 'to' => '2026-12-20']))->assertOk();
    }
});

it('shows lending on Home and in the account, only when there is any', function () {
    Livewire::test(Home::class)->assertDontSee(__('loans.lent'));
    lendMoney($this->rahim, '1000', ['date' => '2026-12-01', 'return_date' => '2026-12-20']);
    lendMoney($this->rahim, '700', ['return_date' => '2026-12-21']);
    Livewire::test(Home::class)->assertSee(__('loans.lent'))->assertSee('৳1,700')->assertSeeHtml('id="todo-lent"')->assertViewHas('lentDue', fn ($due) => $due->count() === 1);
    Livewire::test(StatementPage::class, ['moneyAccount' => $this->cash])->assertSee(__('enums.item_type.lending'));
});

it('keeps a salesman out of every page', function () {
    $lending = lendMoney($this->rahim, '1000', ['return_date' => '2026-12-20']);
    $back = receiveLending($lending, '100', '100', '0');
    $pages = [route('loans.lent'), route('loans.lent.new'), route('loans.lent.receive'), route('loans.lent.borrowers.show', $this->rahim), route('loans.lent.borrowers.edit', $this->rahim), $lending->correctionUrl(), $back->correctionUrl()];

    foreach ($pages as $page) {
        $this->get($page)->assertOk();
    }

    $this->actingAs(User::factory()->salesman()->create());

    foreach ($pages as $page) {
        $this->get($page)->assertForbidden();
    }
    $this->get(route('home'))->assertOk()->assertDontSee('Rahim')->assertDontSee(route('loans.lent'));
});

it('reviews money back with all the borrower owes, and names the lending it is for', function () {
    lendMoney($this->rahim, '700');
    $lending = lendMoney($this->rahim, '1000', ['description' => 'Shop rent']);
    $review = Livewire::test(MoneyBackPage::class, ['lending' => (string) $lending->id])->set('form.amount', '400')->call('save')->get('confirmReview');

    expect(array_column($review['sums'], 'value', 'label'))->toMatchArray([__('loans.owes_now', ['name' => 'Rahim']) => '৳1,700', __('loans.owes_after', ['name' => 'Rahim']) => '৳1,300'])
        ->and(array_column($review['facts'], 'value', 'label'))->toHaveKey(__('loans.which_lending'), 'Shop rent, 20/12/2026');
});
