<?php

use App\Actions\Money\SaveMoneyAccount;
use App\Actions\Money\SetMoneyAccountActive;
use App\Enums\AccountCode;
use App\Enums\LogAction;
use App\Enums\MoneyAccountType;
use App\Livewire\Money\AccountFormPage;
use App\Livewire\Money\AccountsPage;
use App\Models\Account;
use App\Models\ActivityLog;
use App\Models\MoneyAccount;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;

beforeEach(fn () => $this->actingAs(User::factory()->owner()->create()));

function addBank(string $name = 'City Bank'): MoneyAccount
{
    return app(SaveMoneyAccount::class)->handle(['name' => $name, 'type' => 'bank', 'bank_name' => 'City Bank PLC', 'branch' => 'Mirpur', 'account_number' => '123-456']);
}

it('starts with one cash account', function () {
    $cash = MoneyAccount::sole();

    expect($cash->type)->toBe(MoneyAccountType::Cash)->and($cash->account->code)->toBe('1000')->and($cash->balance())->toBe('0.00');
});

it('adds an account with its own place in the books', function () {
    Livewire::test(AccountFormPage::class)->set('form.name', 'bKash')->set('form.type', 'mobile')->call('save')->assertHasNoErrors()
        ->confirmNow()->assertRedirect(route('money.accounts'));
    Livewire::test(AccountsPage::class)->assertSee('bKash');

    $account = MoneyAccount::firstWhere('name', 'bKash');
    expect($account->account->code)->toBe('1001')->and($account->account->name)->toBe('bKash')
        ->and(ActivityLog::sole())->action->toBe(LogAction::Created)->subject_type->toBe('money_account');
});

it('changes the details and the name in the books, but never the type', function () {
    $bank = addBank();
    app(SaveMoneyAccount::class)->handle(['name' => 'City', 'type' => 'cash', 'bank_name' => 'City Bank PLC', 'account_number' => '999'], $bank->id);

    expect($bank->fresh())->name->toBe('City')->type->toBe(MoneyAccountType::Bank)->account_number->toBe('999')->branch->toBeNull()
        ->and($bank->account->fresh()->name)->toBe('City')
        ->and(ActivityLog::latest('id')->first()->old_values)->toEqual(['name' => 'City Bank', 'account_number' => '123-456', 'branch' => 'Mirpur']);
});

it('refuses a repeated name, a missing bank name and an unknown type', function (array $data, string $field) {
    addBank();

    try {
        app(SaveMoneyAccount::class)->handle($data);
        $this->fail('It was accepted.');
    } catch (ValidationException $exception) {
        expect($exception->errors())->toHaveKey($field);
    }
})->with([
    [['name' => ' city  BANK', 'type' => 'mobile'], 'name'],
    [['name' => 'DBBL', 'type' => 'bank', 'bank_name' => ' '], 'bank_name'],
    [['name' => 'X', 'type' => 'gold'], 'type'],
    [['name' => ' ', 'type' => 'cash'], 'name'],
]);

it('switches an account off only when it holds no money', function () {
    $bank = addBank();
    postTestEntry('500.00', $bank->account);

    expect(fn () => app(SetMoneyAccountActive::class)->handle($bank->id, false))->toThrow(ValidationException::class);

    postTestEntry('500.00', Account::fixed(AccountCode::OwnerCapital), $bank->account);
    app(SetMoneyAccountActive::class)->handle($bank->id, false);
    expect($bank->fresh()->is_active)->toBeFalse();
});

it('keeps at least one account on', function () {
    expect(fn () => app(SetMoneyAccountActive::class)->handle(MoneyAccount::sole()->id, false))->toThrow(ValidationException::class);
});

it('shows each balance and the total', function () {
    postTestEntry('320000.00', MoneyAccount::sole()->account);
    postTestEntry('1000.50', addBank()->account);

    Livewire::test(AccountsPage::class)->assertSee('৳3,20,000')->assertSee('৳1,000.50')->assertSee('৳3,21,000.50');
});

it('refuses a salesman', function () {
    $this->actingAs(User::factory()->salesman()->create());

    $this->get(route('money.accounts'))->assertForbidden();
    Livewire::test(AccountsPage::class)->assertForbidden();
    expect(fn () => addBank())->toThrow(AuthorizationException::class)
        ->and(fn () => app(SetMoneyAccountActive::class)->handle(1, false))->toThrow(AuthorizationException::class);
});
