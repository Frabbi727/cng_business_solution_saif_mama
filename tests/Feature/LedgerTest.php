<?php

use App\Enums\AccountCode;
use App\Enums\OperationType;
use App\Models\Account;
use App\Models\JournalEntry;
use App\Models\JournalLine;
use App\Models\User;
use App\Services\LedgerService;
use App\Services\OperationRunner;
use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Support\TestDocument;

beforeEach(function () {
    TestDocument::createTable();
    $this->actingAs(User::factory()->owner()->create());
});

function syncDocument(TestDocument $document): bool
{
    $posted = false;
    app(OperationRunner::class)->run((string) Str::uuid(), OperationType::MoneyEntry, function () use ($document, &$posted) {
        $document->save();
        $posted = app(LedgerService::class)->sync($document);
    });

    return $posted;
}

function depositBalance(?string $asOf = null): string
{
    return app(LedgerService::class)->balance(Account::fixed(AccountCode::SecurityDeposit), $asOf ? CarbonImmutable::parse($asOf) : null);
}

function checkConstraintsNow(): void
{
    DB::statement('set constraints all immediate');
}

/** @return array<string, mixed> */
function rawEntry(): array
{
    $operation = app(OperationRunner::class)->run((string) Str::uuid(), OperationType::MoneyEntry, fn () => null);

    return ['operation_id' => $operation->id, 'date' => '2026-12-01', 'event' => 'test', 'source_type' => 'test_document', 'source_id' => 1, 'created_at' => now()];
}

it('posts a balanced entry without its zero lines', function () {
    expect(syncDocument(new TestDocument(['date' => '2026-12-01', 'amount' => '500.00'])))->toBeTrue();
    checkConstraintsNow();

    expect(JournalLine::count())->toBe(2)
        ->and(depositBalance())->toBe('500.00')
        ->and(depositBalance('2026-11-30'))->toBe('0.00')
        ->and(app(LedgerService::class)->balance(Account::fixed(AccountCode::OwnerCapital)))->toBe('500.00');
});

it('refuses an unbalanced entry and keeps nothing of it', function () {
    expect(fn () => syncDocument(new TestDocument(['date' => '2026-12-01', 'amount' => '500.00', 'credit_amount' => '499.99'])))->toThrow(LogicException::class);

    expect(JournalEntry::count())->toBe(0)->and(TestDocument::count())->toBe(0);
});

it('refuses to post outside an operation', function () {
    $document = TestDocument::create(['date' => '2026-12-01', 'amount' => '500.00']);

    expect(fn () => app(LedgerService::class)->sync($document))->toThrow(LogicException::class);
});

it('has a database that refuses an unbalanced entry', function () {
    $id = DB::table('journal_entries')->insertGetId(rawEntry());
    DB::table('journal_lines')->insert(['journal_entry_id' => $id, 'account_id' => Account::fixed(AccountCode::OwnerCapital)->id, 'debit' => '5.00', 'credit' => '0', 'division' => 'common']);

    expect(fn () => checkConstraintsNow())->toThrow(QueryException::class, 'is not balanced');
});

it('has a database that refuses an entry with no lines', function () {
    DB::table('journal_entries')->insert(rawEntry());

    expect(fn () => checkConstraintsNow())->toThrow(QueryException::class, 'has no lines');
});

it('has a database that never changes what is posted', function (string $sql) {
    syncDocument(new TestDocument(['date' => '2026-12-01', 'amount' => '500.00']));
    checkConstraintsNow();

    expect(fn () => DB::transaction(fn () => DB::statement($sql)))->toThrow(QueryException::class, 'append-only');
})->with([
    "update journal_entries set date = '2026-01-01'", 'delete from journal_entries', 'truncate journal_entries cascade',
    'update journal_lines set debit = 1', 'delete from journal_lines', 'truncate journal_lines',
]);

it('lets an entry be reversed only once', function () {
    $document = new TestDocument(['date' => '2026-12-01', 'amount' => '500.00']);
    syncDocument($document);
    $original = JournalEntry::sole();
    syncDocument($document->fill(['cancelled' => true]));

    expect(fn () => DB::table('journal_entries')->insert([...rawEntry(), 'reverses_id' => $original->id]))->toThrow(QueryException::class, 'reverses_id');
});

it('posts nothing when nothing changed', function () {
    $document = new TestDocument(['date' => '2026-12-01', 'amount' => '500.00']);
    syncDocument($document);

    expect(syncDocument($document->fresh()))->toBeFalse()->and(JournalEntry::count())->toBe(1);
});

it('corrects by reversing on the old date and posting on the new one', function () {
    $document = new TestDocument(['date' => '2026-11-10', 'amount' => '500.00']);
    syncDocument($document);
    syncDocument($document->fill(['date' => '2026-12-05', 'amount' => '700.00']));

    $live = JournalEntry::live()->sole();
    expect($live->date->toDateString())->toBe('2026-12-05')
        ->and(JournalEntry::count())->toBe(3)
        ->and(JournalEntry::whereNotNull('reverses_id')->sole()->date->toDateString())->toBe('2026-11-10')
        ->and(depositBalance('2026-11-30'))->toBe('0.00')
        ->and(depositBalance('2026-12-05'))->toBe('700.00');
});

it('leaves no live entry for a cancelled row', function () {
    $document = new TestDocument(['date' => '2026-12-01', 'amount' => '500.00']);
    syncDocument($document);
    syncDocument($document->fill(['cancelled' => true]));

    expect(JournalEntry::live()->count())->toBe(0)->and(depositBalance())->toBe('0.00');
});
