<?php

use App\Actions\Lending\CorrectLending;
use App\Actions\Lending\CorrectLendingCollection;
use App\Actions\Lending\LendMoney;
use App\Actions\Lending\ReceiveLending;
use App\Enums\AccountCode;
use App\Enums\LendingState;
use App\Exceptions\BelowZeroException;
use App\Models\Borrower;
use App\Models\JournalEntry;
use App\Models\JournalLine;
use App\Models\Lending;
use App\Models\LendingCollection;
use App\Models\MoneyAccount;
use App\Models\User;
use App\Services\AccountsChecker;
use App\Services\LedgerService;
use App\Services\LendingCalculator;
use App\Services\ReportService;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-20 11:00', 'Asia/Dhaka'));
    $this->actingAs(User::factory()->owner()->create());
    $this->cash = MoneyAccount::query()->orderBy('id')->firstOrFail();
    recordMoney('owner_in', '100000', ['date' => '2026-11-01']);
    $this->rahim = Borrower::factory()->create(['name' => 'Rahim']);
    $this->profit = fn (): string => app(ReportService::class)->profit(today()->subYear()->toImmutable(), today()->toImmutable())['total'];
    $this->sums = fn (Lending $lending): array => app(LendingCalculator::class)->sums([$lending->id])[$lending->id];
});

it('keeps the principal out of profit and counts the interest when it comes (worked example 3)', function () {
    $lending = lendMoney($this->rahim, '50000', ['interest_type' => 'fixed', 'interest_value' => '5000']);

    expect($this->cash->balance())->toBe('50000.00')->and(balanceOf(AccountCode::MoneyLent))->toBe('50000.00')->and(($this->profit)())->toBe('0.00');

    receiveLending($lending, '22000', '20000', '2000');

    expect($this->cash->balance())->toBe('72000.00')
        ->and(balanceOf(AccountCode::MoneyLent))->toBe('30000.00')
        ->and(balanceOf(AccountCode::LendingInterest))->toBe('2000.00')
        ->and(balanceOf(AccountCode::InterestIncome))->toBe('0.00')
        ->and(($this->profit)())->toBe('2000.00')
        ->and(($this->sums)($lending))->toBe(['back' => '20000.00', 'interest' => '2000.00', 'waived' => '0.00', 'left' => '30000.00', 'interest_left' => '3000.00'])
        ->and(app(LedgerService::class)->borrowerBalances([$this->rahim->id]))->toBe([$this->rahim->id => '30000.00'])
        ->and(app(AccountsChecker::class)->run())->toBe([]);
});

it('names the borrower on every line of money lent', function () {
    $lending = lendMoney($this->rahim, '500');
    receiveLending($lending, '100', '100', '0');

    expect(JournalLine::query()->whereHas('account', fn ($account) => $account->where('code', '1400'))->pluck('borrower_id')->all())->toBe([$this->rahim->id, $this->rahim->id]);
});

it('moves no cash for money that was already lent before the app', function () {
    lendMoney($this->rahim, '30000', ['already_running' => true]);

    expect($this->cash->balance())->toBe('100000.00')
        ->and(balanceOf(AccountCode::MoneyLent))->toBe('30000.00')
        ->and(balanceOf(AccountCode::OwnerCapital))->toBe('130000.00')
        ->and(($this->profit)())->toBe('0.00')
        ->and(app(AccountsChecker::class)->run())->toBe([]);
});

it('works out a percentage once, on the whole amount', function () {
    expect(lendMoney($this->rahim, '33333.33', ['interest_type' => 'percent', 'interest_value' => '12.5'])->interest)->toBe('4166.67')
        ->and(lendMoney($this->rahim, '1000', ['interest_type' => 'none', 'interest_value' => '50'])->interest)->toBe('0.00');
});

it('divides money over accounts when lending and when it comes back', function () {
    $bkash = addMoneyAccount();
    recordMoney('owner_in', '1000', ['money_account_id' => $bkash->id]);
    $lending = lendMoney($this->rahim, '1500', ['lines' => [['money_account_id' => $this->cash->id, 'amount' => '1000'], ['money_account_id' => $bkash->id, 'amount' => '500']]]);
    receiveLending($lending, '600', '600', '0', ['lines' => [['money_account_id' => $this->cash->id, 'amount' => '100'], ['money_account_id' => $bkash->id, 'amount' => '500']]]);

    expect($this->cash->balance())->toBe('99100.00')->and($bkash->balance())->toBe('1000.00');
});

it('adds a new borrower together with the lending, or neither', function () {
    $new = ['borrower_id' => '', 'new_borrower' => ['name' => 'Karim', 'phone' => '০১৭১১০০০০০২', 'note' => '']];
    expect(fn () => lendMoney(null, '0', $new))->toThrow(ValidationException::class)
        ->and(fn () => lendMoney(null, '10', ['borrower_id' => '', 'new_borrower' => ['name' => '']]))->toThrow(ValidationException::class)
        ->and(fn () => lendMoney(null, '999999', $new, false))->toThrow(BelowZeroException::class)
        ->and(Borrower::query()->count())->toBe(1);

    expect(lendMoney(null, '10', $new)->borrower->only(['name', 'phone']))->toBe(['name' => 'Karim', 'phone' => '01711000002']);
});

it('refuses a lending that cannot be right', function (array $change, string $field) {
    try {
        lendMoney($this->rahim, '500', $change);
        $this->fail('It was saved.');
    } catch (ValidationException $exception) {
        expect(array_keys($exception->errors()))->toContain($field);
    }
    expect(Lending::query()->count())->toBe(0)->and($this->cash->balance())->toBe('100000.00');
})->with([
    'no borrower' => [['borrower_id' => ''], 'borrower_id'],
    'no amount' => [['amount' => ''], 'amount'],
    'tomorrow' => [['date' => '2026-12-21'], 'date'],
    'back before it was lent' => [['return_date' => '2026-12-19'], 'return_date'],
    'a wrong return date' => [['return_date' => 'soon'], 'return_date'],
    'interest without an amount' => [['interest_type' => 'fixed', 'interest_value' => ''], 'interest_value'],
    'more than 100 percent' => [['interest_type' => 'percent', 'interest_value' => '100.01'], 'interest_value'],
    'an unknown kind of interest' => [['interest_type' => 'daily'], 'interest_type'],
    'no account' => [['lines' => []], 'lines'],
]);

it('refuses money back that cannot be right', function (array $change, string $field) {
    $lending = lendMoney($this->rahim, '1000');
    try {
        receiveLending($lending, '500', '400', '100', $change);
        $this->fail('It was saved.');
    } catch (ValidationException $exception) {
        expect(array_keys($exception->errors()))->toContain($field);
    }
    expect(LendingCollection::query()->count())->toBe(0)->and($this->cash->balance())->toBe('99000.00');
})->with([
    'a wrong split' => [['interest' => '99'], 'principal'],
    'more than is out' => [['amount' => '1100.01', 'principal' => '1000.01'], 'principal'],
    'before it was lent' => [['date' => '2026-12-19'], 'date'],
    'tomorrow' => [['date' => '2026-12-21'], 'date'],
    'no lending' => [['lending_id' => ''], 'lending_id'],
    'a half typed interest' => [['interest' => 'x'], 'interest'],
    'nothing' => [['amount' => '0', 'principal' => '0', 'interest' => '0'], 'amount'],
]);

it('takes the last of the money, and interest that comes later', function () {
    $lending = lendMoney($this->rahim, '1000', ['interest_type' => 'fixed', 'interest_value' => '100']);
    receiveLending($lending, '1000', '1000', '0');
    expect(($this->sums)($lending))->toMatchArray(['left' => '0.00', 'interest_left' => '100.00'])
        ->and(fn () => receiveLending($lending, '1', '1', '0'))->toThrow(ValidationException::class);

    receiveLending($lending, '150', '0', '150');
    expect(($this->sums)($lending))->toMatchArray(['interest' => '150.00', 'interest_left' => '0.00'])->and(balanceOf(AccountCode::LendingInterest))->toBe('150.00');
});

it('suggests the interest in proportion, and the rest with the last payment', function (string $amount, array $parts) {
    $lending = lendMoney($this->rahim, '50000', ['interest_type' => 'fixed', 'interest_value' => '5000']);

    expect(app(LendingCalculator::class)->suggest($lending, $amount))->toBe($parts);
})->with([
    ['22000', ['principal' => '20000.00', 'interest' => '2000.00']],
    ['100', ['principal' => '90.91', 'interest' => '9.09']],
    ['55000', ['principal' => '50000.00', 'interest' => '5000.00']],
    ['56000', ['principal' => '50000.00', 'interest' => '5000.00']],
]);

it('saves a double tap once', function () {
    $id = (string) Str::uuid();
    $form = lendingForm($this->rahim, '500');
    $first = app(LendMoney::class)->handle($id, $form);
    expect(app(LendMoney::class)->handle($id, $form)->id)->toBe($first->id);

    $id = (string) Str::uuid();
    $form = moneyBackForm($first, '200', '200', '0');
    app(ReceiveLending::class)->handle($id, $form);
    app(ReceiveLending::class)->handle($id, $form);

    expect(Lending::query()->count())->toBe(1)->and(LendingCollection::query()->count())->toBe(1)->and($this->cash->balance())->toBe('99700.00');
});

it('refuses a repeat the owner has not seen, and saves one they agreed to', function () {
    $lending = lendMoney($this->rahim, '1000');
    $back = receiveLending($lending, '100', '100', '0');
    $save = fn (array $seen) => app(ReceiveLending::class)->handle((string) Str::uuid(), moneyBackForm($lending, '100', '100', '0'), $seen);
    $lend = fn (array $seen) => app(LendMoney::class)->handle((string) Str::uuid(), lendingForm($this->rahim, '1000'), true, $seen);

    expect(fn () => $save([]))->toThrow(ValidationException::class)->and(fn () => $lend([]))->toThrow(ValidationException::class);
    $save([$back->id]);
    $lend([$lending->id]);
    expect(LendingCollection::query()->count())->toBe(2)->and(Lending::query()->count())->toBe(2);
});

it('asks before an account goes below zero', function () {
    expect(fn () => lendMoney($this->rahim, '100000.01', [], false))->toThrow(BelowZeroException::class);
    lendMoney($this->rahim, '100000.01');
    expect($this->cash->balance())->toBe('-0.01');
});

it('corrects a lending and keeps the old entry in the books', function () {
    $karim = Borrower::factory()->create();
    $lending = lendMoney($this->rahim, '1000');
    receiveLending($lending, '600', '600', '0');
    $entries = JournalEntry::query()->count();

    expect(fn () => correctDocument(CorrectLending::class, $lending, lendingForm($this->rahim, '599.99')))->toThrow(ValidationException::class)
        ->and(fn () => correctDocument(CorrectLending::class, $lending, null))->toThrow(ValidationException::class)
        ->and(JournalEntry::query()->count())->toBe($entries);

    correctDocument(CorrectLending::class, $lending, lendingForm($karim, '2000'));
    expect(app(LedgerService::class)->borrowerBalances([$this->rahim->id, $karim->id]))->toBe([$this->rahim->id => '0.00', $karim->id => '1400.00'])
        ->and($this->cash->balance())->toBe('98600.00')
        ->and(JournalEntry::query()->whereNotNull('reverses_id')->count())->toBe(2)
        ->and(app(AccountsChecker::class)->run())->toBe([]);
});

it('does not let the lending day move past money that already came back', function () {
    $lending = lendMoney($this->rahim, '1000', ['date' => '2026-12-01']);
    receiveLending($lending, '600', '600', '0', ['date' => '2026-12-10']);

    expect(fn () => correctDocument(CorrectLending::class, $lending, lendingForm($this->rahim, '1000', ['date' => '2026-12-11'])))->toThrow(ValidationException::class);
    correctDocument(CorrectLending::class, $lending, lendingForm($this->rahim, '1000', ['date' => '2026-12-10']));
    expect($lending->fresh()->date->toDateString())->toBe('2026-12-10');
});

it('corrects and deletes money back, and profit is as if it never came', function () {
    $lending = lendMoney($this->rahim, '1000');
    $back = receiveLending($lending, '600', '500', '100');
    correctDocument(CorrectLendingCollection::class, $back, moneyBackForm($lending, '700', '500', '200'));
    expect(($this->profit)())->toBe('200.00')->and(fn () => correctDocument(CorrectLendingCollection::class, $back, moneyBackForm($lending, '1001', '1001', '0')))->toThrow(ValidationException::class);

    correctDocument(CorrectLendingCollection::class, $back->fresh(), null);
    expect(($this->profit)())->toBe('0.00')->and(balanceOf(AccountCode::MoneyLent))->toBe('1000.00');

    correctDocument(CorrectLending::class, $lending, null);
    expect($this->cash->balance())->toBe('100000.00')->and(balanceOf(AccountCode::MoneyLent))->toBe('0.00')
        ->and($back->fresh()->cancelled_by)->toBe(auth()->id())
        ->and(fn () => receiveLending($lending, '1', '1', '0'))->toThrow(ValidationException::class)
        ->and(app(AccountsChecker::class)->run())->toBe([]);
});

it('is overdue only after the expected day, and only while principal is out', function () {
    $lending = lendMoney($this->rahim, '1000', ['return_date' => '2026-12-21', 'interest_type' => 'fixed', 'interest_value' => '10']);
    $open = lendMoney($this->rahim, '1000');
    $state = fn (Lending $lending): LendingState => app(LendingCalculator::class)->state($lending, ($this->sums)($lending));

    $this->travelTo(CarbonImmutable::parse('2026-12-21 23:00', 'Asia/Dhaka'));
    expect($state($lending))->toBe(LendingState::Out);
    $this->travelTo(CarbonImmutable::parse('2026-12-22 00:10', 'Asia/Dhaka'));
    expect($state($lending))->toBe(LendingState::Overdue)->and($state($open))->toBe(LendingState::Out);
    receiveLending($lending, '1000', '1000', '0');
    expect($state($lending))->toBe(LendingState::Returned);
});

it('finds a planted difference between the records and the books', function (string $sql) {
    receiveLending(lendMoney($this->rahim, '1000'), '100', '100', '0');
    expect(app(AccountsChecker::class)->run())->toBe([]);
    DB::statement($sql);
    expect(collect(app(AccountsChecker::class)->run())->firstWhere('key', 'loans.check_lent_differs')['data']['name'])->toBe('Rahim');
})->with([
    'update lendings set amount = amount + 1',
    'update lending_collections set principal = principal - 1, interest = interest + 1',
]);

it('is only for the owner', function () {
    $lending = lendMoney($this->rahim, '1000');
    $this->actingAs(User::factory()->salesman()->create());

    expect(fn () => lendMoney($this->rahim, '1'))->toThrow(AuthorizationException::class)
        ->and(fn () => receiveLending($lending, '1', '1', '0'))->toThrow(AuthorizationException::class);
});

it('corrects a lending that has several payments back', function () {
    $lending = lendMoney(Borrower::factory()->create(), '500');
    receiveLending($lending, '100', '100', '0');
    receiveLending($lending, '50', '50', '0');
    correctDocument(CorrectLending::class, $lending, lendingForm($lending->borrower, '500', ['note' => 'নতুন']));

    expect($lending->fresh()->note)->toBe('নতুন')->and(app(AccountsChecker::class)->run())->toBe([]);
});

it('refuses more principal back than is left before the review', function () {
    $lending = lendMoney(Borrower::factory()->create(), '500');
    expect(fn () => app(ReceiveLending::class)->validate(moneyBackForm($lending, '600', '600', '0')))->toThrow(ValidationException::class);
    $back = receiveLending($lending, '500', '500', '0');
    correctDocument(CorrectLendingCollection::class, $back, moneyBackForm($lending, '400', '400', '0'));
    expect($back->fresh()->principal)->toBe('400.00');
});
