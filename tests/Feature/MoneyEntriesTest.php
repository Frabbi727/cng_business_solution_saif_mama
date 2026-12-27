<?php

use App\Actions\Money\RecordMoneyEntry;
use App\Actions\Money\SetMoneyAccountActive;
use App\Enums\AccountCode;
use App\Enums\LogAction;
use App\Exceptions\BelowZeroException;
use App\Livewire\Money\OwnerMoneyPage;
use App\Livewire\Money\TransferPage;
use App\Models\Account;
use App\Models\ActivityLog;
use App\Models\ExpenseCategory;
use App\Models\JournalEntry;
use App\Models\JournalLine;
use App\Models\MoneyAccount;
use App\Models\MoneyEntry;
use App\Models\User;
use App\Services\LedgerService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;

beforeEach(function () {
    $this->travelTo('2026-12-25 15:00:00');
    $this->actingAs(User::factory()->owner()->create());
    $this->cash = MoneyAccount::sole();
});

/** @return array<string, array{string, string}> account code => [debit, credit] */
function postedLines(): array
{
    return JournalLine::with('account')->get()->mapWithKeys(fn ($line) => [$line->account->code => [$line->debit, $line->credit]])->all();
}

it('posts the right lines for each kind of entry', function (string $type, string $debit, string $credit) {
    $entry = recordMoney($type, '৫,০০০');

    expect(postedLines())->toEqual([$debit => ['5000.00', '0.00'], $credit => ['0.00', '5000.00']])
        ->and($entry->amount)->toBe('5000.00')
        ->and(JournalEntry::sole())->event->toBe($type)->source_type->toBe('money_entry');
})->with([
    ['owner_in', '1000', '3000'], ['owner_out', '3100', '1000'], ['deposit_paid', '1310', '1000'], ['other_income', '1000', '4200'],
]);

it('takes a returned deposit back out of the deposit account', function () {
    recordMoney('deposit_paid', '5000');
    recordMoney('deposit_back', '2000');

    expect(balanceOf(AccountCode::SecurityDeposit))->toBe('3000.00')->and($this->cash->balance())->toBe('-3000.00');
});

it('moves money with a fee', function () {
    recordMoney('owner_in', '50000');
    $bkash = addMoneyAccount();
    recordMoney('transfer', '10000', ['to_money_account_id' => $bkash->id, 'fee' => '20']);

    expect($this->cash->balance())->toBe('39980.00')->and($bkash->balance())->toBe('10000.00')
        ->and(app(LedgerService::class)->balance(ExpenseCategory::bankCharge()->account))->toBe('20.00')
        ->and(balanceOf(AccountCode::OwnerCapital))->toBe('50000.00');
});

it('refuses wrong entries', function (array $change, string $field) {
    $off = addMoneyAccount('Old');
    app(SetMoneyAccountActive::class)->handle($off->id, false);
    $change = array_map(fn ($value) => $value === 'OFF' ? $off->id : ($value === 'CASH' ? $this->cash->id : $value), $change);

    try {
        recordMoney('transfer', '100', ['to_money_account_id' => addMoneyAccount()->id, ...$change]);
        $this->fail('It was accepted.');
    } catch (ValidationException $exception) {
        expect($exception->errors())->toHaveKey($field)->and(MoneyEntry::count())->toBe(0);
    }
})->with([
    'same account' => [['to_money_account_id' => 'CASH'], 'to_money_account_id'],
    'no second account' => [['to_money_account_id' => ''], 'to_money_account_id'],
    'switched off, to' => [['to_money_account_id' => 'OFF'], 'to_money_account_id'],
    'switched off, from' => [['money_account_id' => 'OFF'], 'money_account_id'],
    'tomorrow' => [['date' => '2026-12-26'], 'date'],
    'no such day' => [['date' => '2026-02-31'], 'date'],
    'zero' => [['amount' => '0'], 'amount'],
    'year 26' => [['date' => '0026-12-20'], 'date'],
    'too much' => [['amount' => '1000000000'], 'amount'],
    'a list as amount' => [['amount' => ['5']], 'amount'],
    'a list as fee' => [['fee' => ['5']], 'fee'],
    'three decimals' => [['amount' => '1.234'], 'amount'],
    'negative fee' => [['fee' => '-5'], 'fee'],
    'unknown type' => [['type' => 'gift'], 'type'],
]);

it('refuses to take back more deposit than was given, on any day', function (string $amount, string $date) {
    recordMoney('deposit_paid', '5000', ['date' => '2026-12-10']);

    expect(fn () => recordMoney('deposit_back', $amount, ['date' => $date]))->toThrow(ValidationException::class);
    expect(balanceOf(AccountCode::SecurityDeposit))->toBe('5000.00');
})->with([['5000.01', '2026-12-20'], ['1000', '2026-12-09']]);

it('stops below zero until the owner agrees', function () {
    recordMoney('owner_in', '1000');

    expect(fn () => recordMoney('owner_out', '1500', acceptBelowZero: false))->toThrow(BelowZeroException::class);
    expect(MoneyEntry::count())->toBe(1)->and($this->cash->balance())->toBe('1000.00');

    recordMoney('owner_out', '1500', acceptBelowZero: true);
    expect($this->cash->balance())->toBe('-500.00');
});

it('also warns when only a past day goes below zero', function () {
    recordMoney('owner_in', '1000', ['date' => '2026-12-10']);
    recordMoney('owner_in', '5000', ['date' => '2026-12-20']);

    expect(fn () => recordMoney('owner_out', '1500', ['date' => '2026-12-12'], false))->toThrow(BelowZeroException::class);
});

it('does not warn when money comes in, or when an account just reaches zero', function () {
    recordMoney('owner_in', '1000', acceptBelowZero: false);
    recordMoney('owner_out', '1000', acceptBelowZero: false);
    recordMoney('owner_out', '50');
    recordMoney('owner_in', '20', acceptBelowZero: false);

    expect($this->cash->balance())->toBe('-30.00');
});

it('asks once, asks again below zero, then saves', function () {
    $page = Livewire::test(OwnerMoneyPage::class)->set('form.amount', '1,500')->set('form.note', 'বাজার')->call('save')->assertHasNoErrors();
    expect($page->get('confirmReview')['route'])->toBe(['from' => $this->cash->name, 'to' => __('money.the_owner'), 'amount' => '৳1,500'])->and(MoneyEntry::count())->toBe(0);

    $page->confirmNow();
    expect($page->get('confirmMessage'))->toContain($this->cash->name)->and(MoneyEntry::count())->toBe(0);

    $page->confirmNow()->assertSet('confirmMessage', null)->assertSet('form.amount', '');
    expect(MoneyEntry::sole())->amount->toBe('1500.00')->note->toBe('বাজার')->and(MoneyEntry::sole()->type->value)->toBe('owner_out');
});

it('saves once when the same request arrives twice', function () {
    $id = (string) Str::uuid();
    $data = ['type' => 'owner_in', 'amount' => '500', 'date' => '2026-12-25', 'money_account_id' => $this->cash->id];

    $first = app(RecordMoneyEntry::class)->handle($id, $data);
    $second = app(RecordMoneyEntry::class)->handle($id, $data);

    expect($second->is($first))->toBeTrue()->and(MoneyEntry::count())->toBe(1)->and($this->cash->balance())->toBe('500.00')->and(ActivityLog::count())->toBe(1);
});

it('gives the next entry on the same page its own request', function () {
    $page = Livewire::test(OwnerMoneyPage::class)->set('form.type', 'owner_in');
    foreach (['100', '200'] as $amount) {
        $page->set('form.amount', $amount)->call('save')->confirmNow();
    }

    expect($this->cash->balance())->toBe('300.00');
});

it('transfers through the page', function () {
    recordMoney('owner_in', '1000');
    $bkash = addMoneyAccount();

    Livewire::test(TransferPage::class)->set('form.money_account_id', (string) $this->cash->id)->set('form.to_money_account_id', (string) $bkash->id)
        ->set('form.amount', '400')->set('form.fee', '5')->call('save')->assertHasNoErrors()->confirmNow();

    expect($bkash->balance())->toBe('400.00')->and($this->cash->balance())->toBe('595.00');
});

it('does not let the owner money page make a transfer', function () {
    Livewire::test(OwnerMoneyPage::class)->set('form.type', 'transfer')->set('form.amount', '5')->call('save')->assertHasErrors('form.type');
});

it('logs the entry in plain words', function () {
    recordMoney('owner_in', '120000', ['note' => 'শুরু']);

    $log = ActivityLog::sole();
    expect($log->action)->toBe(LogAction::Created)->and($log->summary())->toContain('৳1,20,000')->toContain(__('enums.money_entry_type.owner_in'))
        ->and(collect($log->changes())->pluck('new')->all())->toContain('৳1,20,000', '20/12/2026', $this->cash->name, 'শুরু');
});

it('has a database that refuses impossible rows', function (array $change) {
    $row = ['type' => 'transfer', 'date' => '2026-12-01', 'money_account_id' => $this->cash->id, 'to_money_account_id' => addMoneyAccount()->id, 'amount' => '5', 'fee' => '0', 'created_by' => auth()->id()];
    $change = array_map(fn ($value) => $value === 'CASH' ? $this->cash->id : $value, $change);

    expect(fn () => DB::table('money_entries')->insert([...$row, ...$change]))->toThrow(QueryException::class);
})->with([[['amount' => '0']], [['to_money_account_id' => null]], [['to_money_account_id' => 'CASH']], [['type' => 'owner_in']], [['type' => 'owner_in', 'to_money_account_id' => null, 'fee' => '5']]]);

it('refuses a salesman', function () {
    $this->actingAs(User::factory()->salesman()->create());

    foreach (['money.owner' => OwnerMoneyPage::class, 'money.transfer' => TransferPage::class] as $route => $page) {
        $this->get(route($route))->assertForbidden();
        Livewire::test($page)->assertForbidden();
    }
    expect(fn () => recordMoney('owner_in', '5'))->toThrow(AuthorizationException::class);
});

it('does not take a double tap as agreement to go below zero', function () {
    $page = Livewire::test(OwnerMoneyPage::class)->set('form.amount', '500')->call('save');
    $firstTap = $page->get('confirmToken');

    $page->call('confirmed', $firstTap)->call('confirmed', $firstTap);
    expect(MoneyEntry::count())->toBe(0)->and($page->get('confirmMessage'))->toContain($this->cash->name);
});

it('says so when an earlier tap was saved with another amount', function () {
    $page = Livewire::test(OwnerMoneyPage::class)->set('form.type', 'owner_in')->set('form.amount', '500');
    // The first save reached the books, but its answer never reached the page.
    app(RecordMoneyEntry::class)->handle($page->get('requestId'), $page->get('form'));

    $page->set('form.amount', '600')->call('save')->confirmNow();
    $entry = MoneyEntry::sole();
    expect($entry->amount)->toBe('500.00');
    $page->assertSee(__('money.saved_earlier', ['amount' => '৳500']))->assertSee(route('money.entries.edit', $entry))
        ->assertNotDispatched('toast');

    $page->set('form.amount', '20')->call('save')->confirmNow()->assertDontSee(__('money.saved_earlier', ['amount' => '৳500']));
    expect(MoneyEntry::count())->toBe(2);
});

it('gives a message when the form is emptied', function () {
    Livewire::test(OwnerMoneyPage::class)->set('form', [])->call('save')->assertHasErrors(['form.type', 'form.amount', 'form.date']);
});
