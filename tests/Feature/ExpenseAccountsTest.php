<?php

use App\Actions\Lists\DeleteListItem;
use App\Actions\Lists\SaveListItem;
use App\Actions\Lists\ToggleListItem;
use App\Enums\AccountCode;
use App\Enums\AccountType;
use App\Enums\ListType;
use App\Enums\OperationType;
use App\Models\Account;
use App\Models\ExpenseCategory;
use App\Models\User;
use App\Services\OperationRunner;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

beforeEach(fn () => $this->actingAs(User::factory()->owner()->create()));

function saveCategory(string $name, ?int $id = null): ExpenseCategory
{
    return app(SaveListItem::class)->handle(ListType::ExpenseCategories, ['name' => $name], $id);
}

it('has every fixed account and the bank charge category from the start', function () {
    foreach (AccountCode::cases() as $code) {
        expect(Account::fixed($code)->type)->toBe($code->type());
    }

    $bankCharge = ExpenseCategory::bankCharge();
    expect($bankCharge->name)->toBe('ব্যাংক চার্জ')->and($bankCharge->account->code)->toBe('6000')->and($bankCharge->account->type)->toBe(AccountType::Expense);
});

it('gives each new category the next account and keeps the names the same', function () {
    $rent = saveCategory('Rent');
    $tea = saveCategory('Tea');
    expect([$rent->account->code, $tea->account->code])->toBe(['6001', '6002']);

    saveCategory('Shop rent', $rent->id);
    expect($rent->account->fresh()->name)->toBe('Shop rent');
});

it('removes the account of a deleted unused category', function () {
    $rent = saveCategory('Rent');
    app(DeleteListItem::class)->handle(ListType::ExpenseCategories, $rent->id);

    expect(Account::whereKey($rent->account_id)->exists())->toBeFalse();
});

it('keeps a category whose account has entries', function () {
    $rent = saveCategory('Rent');
    $operation = app(OperationRunner::class)->run((string) Str::uuid(), OperationType::MoneyEntry, fn () => null);
    $entry = DB::table('journal_entries')->insertGetId(['operation_id' => $operation->id, 'date' => '2026-12-01', 'event' => 'test', 'source_type' => 'x', 'source_id' => 1, 'created_at' => now()]);
    DB::table('journal_lines')->insert(['journal_entry_id' => $entry, 'account_id' => $rent->account_id, 'debit' => '5', 'credit' => '0', 'division' => 'common']);
    DB::table('journal_lines')->insert(['journal_entry_id' => $entry, 'account_id' => Account::fixed(AccountCode::UnpaidBills)->id, 'debit' => '0', 'credit' => '5', 'division' => 'common']);

    expect(fn () => app(DeleteListItem::class)->handle(ListType::ExpenseCategories, $rent->id))->toThrow(ValidationException::class);
    expect($rent->fresh())->not->toBeNull()->and($rent->account->fresh())->not->toBeNull();
});

it('lets bank charge be renamed only', function () {
    $id = ExpenseCategory::bankCharge()->id;

    expect(fn () => app(DeleteListItem::class)->handle(ListType::ExpenseCategories, $id))->toThrow(ValidationException::class)
        ->and(fn () => app(ToggleListItem::class)->handle(ListType::ExpenseCategories, $id, false))->toThrow(ValidationException::class);

    saveCategory('Bank fee', $id);
    expect(ExpenseCategory::bankCharge())->name->toBe('Bank fee')->is_active->toBeTrue();
});

it('still seeds the common categories, each with an account', function () {
    $this->seed(DatabaseSeeder::class);

    expect(ExpenseCategory::pluck('name')->all())->toContain('দোকান ভাড়া', 'ব্যাংক চার্জ')
        ->and(ExpenseCategory::whereNull('account_id')->count())->toBe(0);
});
