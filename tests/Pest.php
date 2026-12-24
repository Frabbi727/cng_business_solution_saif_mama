<?php

use App\Actions\Money\RecordMoneyEntry;
use App\Actions\Money\SaveMoneyAccount;
use App\Enums\AccountCode;
use App\Enums\OperationType;
use App\Models\Account;
use App\Models\MoneyAccount;
use App\Models\MoneyEntry;
use App\Services\LedgerService;
use App\Services\OperationRunner;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Livewire\Features\SupportTesting\Testable;
use Tests\Support\TestDocument;
use Tests\TestCase;

pest()->extend(TestCase::class)->use(RefreshDatabase::class)
    ->beforeEach(fn () => $this->withoutVite())
    ->in('Feature');

/**
 * Post a balanced entry straight into the books: money into one account, out of another.
 */
function postTestEntry(string $amount, Account $debit, ?Account $credit = null, string $date = '2026-12-01'): void
{
    $operation = app(OperationRunner::class)->run((string) Str::uuid(), OperationType::MoneyEntry, fn () => null);
    $entry = DB::table('journal_entries')->insertGetId([
        'operation_id' => $operation->id, 'date' => $date, 'event' => 'test', 'source_type' => 'test_document', 'source_id' => 1, 'created_at' => now(),
    ]);
    $credit ??= Account::fixed(AccountCode::OwnerCapital);
    DB::table('journal_lines')->insert([
        ['journal_entry_id' => $entry, 'account_id' => $debit->id, 'debit' => $amount, 'credit' => '0', 'division' => 'common'],
        ['journal_entry_id' => $entry, 'account_id' => $credit->id, 'debit' => '0', 'credit' => $amount, 'division' => 'common'],
    ]);
}

function balanceOf(AccountCode $code): string
{
    return app(LedgerService::class)->balance(Account::fixed($code));
}

/**
 * @param  array<string, mixed>  $data
 */
function recordMoney(string $type, string $amount, array $data = [], bool $acceptBelowZero = true): MoneyEntry
{
    return app(RecordMoneyEntry::class)->handle((string) Str::uuid(), [
        'type' => $type, 'amount' => $amount, 'date' => '2026-12-20', 'money_account_id' => MoneyAccount::orderBy('id')->value('id'), ...$data,
    ], $acceptBelowZero);
}

function addMoneyAccount(string $name = 'bKash', string $type = 'mobile'): MoneyAccount
{
    return app(SaveMoneyAccount::class)->handle(['name' => $name, 'type' => $type, 'bank_name' => $name]);
}

/**
 * Post 700 taka of baki or dena without a real sale or purchase.
 */
function postParty(?int $customerId = null, ?int $supplierId = null, bool $isCredit = false): TestDocument
{
    if (! Schema::hasTable('test_documents')) {
        TestDocument::createTable();
    }

    return changeTestDocument(new TestDocument, ['date' => '2026-12-01', 'amount' => '700', 'customer_id' => $customerId, 'supplier_id' => $supplierId, 'is_credit' => $isCredit]);
}

/**
 * @param  array<string, mixed>  $values
 */
function changeTestDocument(TestDocument $document, array $values): TestDocument
{
    app(OperationRunner::class)->run((string) Str::uuid(), OperationType::MoneyEntry, function () use ($document, $values): void {
        $document->fill($values)->save();
        app(LedgerService::class)->sync($document);
    });

    return $document;
}

// Tap the button of the question that is on the screen now.
Testable::macro('confirmNow', fn (): Testable => $this->call('confirmed', (string) $this->get('confirmToken')));
Testable::macro('confirmPreviewNow', fn (): Testable => $this->call('confirmPreview', $this->get('correctionId')));
