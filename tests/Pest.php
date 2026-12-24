<?php

use App\Enums\AccountCode;
use App\Enums\OperationType;
use App\Models\Account;
use App\Services\OperationRunner;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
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
