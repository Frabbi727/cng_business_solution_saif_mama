<?php

use App\Actions\Cng\AddUnitCosts;
use App\Actions\Cng\BuyCng;
use App\Actions\Cng\ContractChange;
use App\Actions\Cng\SellCng;
use App\Actions\Customers\ReceivePayment;
use App\Actions\DocumentCorrection;
use App\Actions\Expenses\GiveAdvance;
use App\Actions\Expenses\PayExpense;
use App\Actions\Expenses\RecordExpense;
use App\Actions\Lending\LendMoney;
use App\Actions\Lending\ReceiveLending;
use App\Actions\Loans\AddLoan;
use App\Actions\Loans\SaveLoanEntry;
use App\Actions\Money\RecordMoneyEntry;
use App\Actions\Money\SaveMoneyAccount;
use App\Actions\Parts\AdjustStock;
use App\Actions\Parts\BuyParts;
use App\Actions\Parts\ReturnParts;
use App\Actions\Parts\SellParts;
use App\Actions\Parts\WaivePartSale;
use App\Enums\AccountCode;
use App\Enums\Division;
use App\Enums\LoanEntryType;
use App\Enums\OperationType;
use App\Models\Account;
use App\Models\Borrower;
use App\Models\Brand;
use App\Models\CngModel;
use App\Models\CngUnit;
use App\Models\CngUnitCost;
use App\Models\Contract;
use App\Models\Customer;
use App\Models\CustomerPayment;
use App\Models\Expense;
use App\Models\ExpenseCategory;
use App\Models\ExpensePayment;
use App\Models\Lending;
use App\Models\LendingCollection;
use App\Models\Loan;
use App\Models\LoanEntry;
use App\Models\MoneyAccount;
use App\Models\MoneyEntry;
use App\Models\Part;
use App\Models\PartAdjustment;
use App\Models\PartCategory;
use App\Models\PartReturn;
use App\Models\PartSale;
use App\Models\PartSaleWaiver;
use App\Models\Purchase;
use App\Models\Staff;
use App\Models\StaffAdvance;
use App\Models\Supplier;
use App\Models\Unit;
use App\Services\LedgerService;
use App\Services\OperationRunner;
use App\Services\PostingService;
use App\Support\DocumentNumber;
use App\Support\Money;
use App\Support\PaymentLines;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Livewire\Features\SupportTesting\Testable;
use Random\Engine\Mt19937;
use Random\Randomizer;
use Tests\Support\TestDocument;
use Tests\TestCase;

pest()->extend(TestCase::class)->use(RefreshDatabase::class)
    ->beforeEach(fn () => $this->withoutVite())
    ->in('Feature');

require_once __DIR__.'/Support/contracts.php';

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

/**
 * One CNG as typed on the buy page, with its own chassis and engine number.
 *
 * @param  array<string, mixed>  $change
 * @return array<string, mixed>
 */
function cngRow(array $change = []): array
{
    static $next = 0;
    $next++;
    $brand = Brand::query()->firstOrCreate(['name' => 'Bajaj'], ['used_for' => 'cng', 'is_active' => true]);
    $model = CngModel::query()->firstOrCreate(['brand_id' => $brand->id, 'name' => 'RE'], ['is_active' => true]);

    return [...['brand_id' => $brand->id, 'model_id' => $model->id, 'color_id' => '', 'chassis_no' => "CHASSIS{$next}", 'engine_no' => "ENGINE{$next}", 'price' => '1000', 'carrying' => '', 'decoration' => ''], ...$change];
}

/**
 * @param  list<array<string, mixed>>  $units
 * @param  array<string, mixed>  $data
 * @return array<string, mixed>
 */
function purchaseForm(array $units, array $data = []): array
{
    $line = [['money_account_id' => MoneyAccount::query()->orderBy('id')->value('id'), 'amount' => '']];

    return [...['date' => '2026-12-02', 'supplier_id' => '', 'invoice_no' => '', 'note' => '', 'units' => $units, 'extra_cost' => '', 'extra_lines' => $line, 'paid_now' => '', 'paid_lines' => $line], ...$data];
}

/**
 * @param  list<array<string, mixed>>  $units
 * @param  array<string, mixed>  $data
 */
function buyCng(array $units, array $data = [], bool $acceptBelowZero = true): Purchase
{
    $data['supplier_id'] ??= Supplier::factory()->create()->id;

    return app(BuyCng::class)->handle((string) Str::uuid(), purchaseForm($units, $data), $acceptBelowZero);
}

/**
 * A purchase of several CNGs, as they were entered before each CNG got its own.
 *
 * @param  list<array<string, mixed>>  $units
 * @param  array<string, mixed>  $data
 */
function oldPurchase(array $units, array $data = []): Purchase
{
    $data['supplier_id'] ??= Supplier::factory()->create()->id;
    $buy = app(BuyCng::class);
    $form = purchaseForm([$units[0]], $data);
    $clean = $buy->validate($form);
    $clean['units'] = array_map(fn (array $unit): array => $buy->validate(purchaseForm([$unit], $data))['units'][0], $units);
    $clean['extra_cost'] = Money::sum([...array_column($clean['units'], 'carrying_cost'), ...array_column($clean['units'], 'decoration_cost')]);
    $clean['extra_lines'] = PaymentLines::parse($form['extra_lines'], $clean['extra_cost'], 'extra_lines');

    return app(OperationRunner::class)->run((string) Str::uuid(), OperationType::Purchase, function () use ($buy, $clean): Purchase {
        $purchase = new Purchase(['purchase_no' => DocumentNumber::next(Purchase::class, 'purchase_no', 'P'), 'division' => Division::Cng, 'created_by' => auth()->id()]);
        app(PostingService::class)->apply($clean['date'], true, fn () => $buy->write($purchase, $clean));

        return $purchase;
    })->subject;
}

/** @param array<string, mixed> $data type, name, amount, date, note, lines */
function addUnitCost(int $unitId, array $data, bool $acceptBelowZero = false): CngUnitCost
{
    $costs = [Arr::only($data, ['type', 'name', 'amount'])];

    return app(AddUnitCosts::class)->handle((string) Str::uuid(), $unitId, [...Arr::except($data, ['type', 'name', 'amount']), 'costs' => $costs], $acceptBelowZero);
}

/** @param array<string, mixed> $change */
function partForm(array $change = []): array
{
    return [...[
        'name' => 'Super 4T', 'category_id' => (string) PartCategory::query()->firstOrCreate(['name' => 'Mobil'], ['is_active' => true])->id,
        'brand_id' => (string) Brand::query()->firstOrCreate(['name' => 'Mobil One'], ['used_for' => 'parts', 'is_active' => true])->id,
        'unit_id' => (string) Unit::query()->firstOrCreate(['name' => 'Bottle'], ['is_active' => true])->id,
        'grade' => '20W50', 'size' => '1 L', 'sale_price' => '650', 'min_stock' => '5',
    ], ...$change];
}

/**
 * One product on a purchase as typed: quantity and the price of all of it.
 *
 * @return array<string, string>
 */
function partRow(Part $part, string $qty, string $total): array
{
    return ['part_id' => (string) $part->id, 'qty' => $qty, 'total' => $total];
}

/** @return array{string, string} */
function stockOf(Part $part): array
{
    $part->refresh();

    return [$part->qty_on_hand, $part->stock_value];
}

/**
 * @param  list<array<string, mixed>>  $items
 * @param  array<string, mixed>  $data
 * @return array<string, mixed>
 */
function partsPurchaseForm(array $items, array $data = []): array
{
    return [...collect(purchaseForm([], $data))->except('units')->all(), 'items' => $items];
}

/**
 * @param  list<array<string, mixed>>  $items
 * @param  array<string, mixed>  $data
 */
function buyParts(array $items, array $data = [], bool $acceptBelowZero = true): Purchase
{
    $data['supplier_id'] ??= Supplier::factory()->create()->id;

    return app(BuyParts::class)->handle((string) Str::uuid(), partsPurchaseForm($items, $data), $acceptBelowZero);
}

/**
 * One product on a parts bill as typed.
 *
 * @param  array<string, mixed>  $change
 * @return array<string, mixed>
 */
function saleRow(Part $part, string $qty, string $price, array $change = []): array
{
    return [...['part_id' => (string) $part->id, 'qty' => $qty, 'unit_price' => $price, 'discount_type' => '', 'discount_value' => ''], ...$change];
}

/**
 * @param  list<array<string, mixed>>  $items
 * @param  array<string, mixed>  $data
 * @return array<string, mixed>
 */
function partSaleForm(array $items, array $data = []): array
{
    return [...[
        'date' => today()->toDateString(), 'customer_id' => '', 'new_customer' => null, 'items' => $items, 'discount_type' => '', 'discount_value' => '',
        'paid_now' => '', 'lines' => [['money_account_id' => MoneyAccount::query()->orderBy('id')->value('id'), 'amount' => '']], 'note' => '',
    ], ...$data];
}

/**
 * @param  list<array<string, mixed>>  $items
 * @param  array<string, mixed>  $data
 */
function sellParts(array $items, array $data = [], bool $acceptBelowCost = true): PartSale
{
    return app(SellParts::class)->handle((string) Str::uuid(), partSaleForm($items, $data), $acceptBelowCost);
}

function receivePartsBaki(PartSale $sale, string $amount, ?string $date = null): CustomerPayment
{
    $lines = [['money_account_id' => MoneyAccount::query()->orderBy('id')->value('id'), 'amount' => '']];
    app(ReceivePayment::class)->handle((string) Str::uuid(), $sale->customer_id, $date ?? today()->toDateString(), [], $lines, null, [$sale->id => $amount]);

    return CustomerPayment::query()->latest('id')->firstOrFail();
}

function waiveParts(PartSale $sale, string $amount, string $reason = 'মাফ'): PartSaleWaiver
{
    return app(WaivePartSale::class)->handle((string) Str::uuid(), $sale->id, ['date' => today()->toDateString(), 'amount' => $amount, 'reason' => $reason]);
}

/**
 * @return array<string, mixed>
 */
function returnRow(Part $part, string $qty, string $value, bool $backToStock = true): array
{
    return ['part_id' => (string) $part->id, 'qty' => $qty, 'value' => $value, 'back_to_stock' => $backToStock ? '1' : '0'];
}

/**
 * @param  list<array<string, mixed>>  $items
 * @param  array<string, mixed>  $data
 * @return array<string, mixed>
 */
function partReturnForm(?PartSale $sale, array $items, array $data = []): array
{
    return [...['date' => today()->toDateString(), 'part_sale_id' => (string) $sale?->id, 'items' => $items, 'lines' => [['money_account_id' => MoneyAccount::query()->orderBy('id')->value('id'), 'amount' => '']], 'note' => ''], ...$data];
}

/**
 * @param  list<array<string, mixed>>  $items
 * @param  array<string, mixed>  $data
 */
function returnParts(?PartSale $sale, array $items, array $data = [], bool $acceptBelowZero = true): PartReturn
{
    return app(ReturnParts::class)->handle((string) Str::uuid(), partReturnForm($sale, $items, $data), $acceptBelowZero);
}

/**
 * @param  array<string, mixed>  $data
 */
function adjustStock(Part $part, string $reason, string $qty, array $data = []): PartAdjustment
{
    return app(AdjustStock::class)->handle((string) Str::uuid(), [...['date' => today()->toDateString(), 'part_id' => (string) $part->id, 'kind' => $reason, 'qty' => $qty, 'note' => ''], ...$data]);
}

/**
 * Random numbers of its own for a test. Those of PHP start over in the middle of a test, when a faker of an earlier test is cleaned up.
 */
function randomizer(int $seed): Randomizer
{
    return new Randomizer(new Mt19937($seed));
}

function expenseName(): ExpenseCategory
{
    return ExpenseCategory::query()->firstOrCreate(['name' => 'দোকান ভাড়া'], ['is_active' => true]);
}

/**
 * @param  array<string, mixed>  $data
 * @return array<string, mixed>
 */
function expenseForm(string $amount, array $data = []): array
{
    return [...[
        'expense_category_id' => (string) expenseName()->id, 'division' => 'common', 'period' => today()->format('Y-m'),
        'amount' => $amount, 'date' => today()->toDateString(), 'staff_id' => '', 'advance_used' => '', 'pay' => 'all', 'paid_now' => '',
        'lines' => [['money_account_id' => MoneyAccount::query()->orderBy('id')->value('id'), 'amount' => '']], 'note' => '',
    ], ...$data];
}

/**
 * @param  array<string, mixed>  $data
 */
function recordExpense(string $amount, array $data = []): Expense
{
    return app(RecordExpense::class)->handle((string) Str::uuid(), expenseForm($amount, $data), true);
}

/**
 * @param  array<string, mixed>  $data
 */
function payExpense(Expense $expense, string $amount, array $data = []): ExpensePayment
{
    return app(PayExpense::class)->handle((string) Str::uuid(), $expense->id, [
        'amount' => $amount, 'date' => today()->toDateString(), 'note' => '', 'lines' => [['money_account_id' => MoneyAccount::query()->orderBy('id')->value('id'), 'amount' => '']], ...$data,
    ], true);
}

function giveAdvance(Staff $staff, string $amount): StaffAdvance
{
    return app(GiveAdvance::class)->handle((string) Str::uuid(), [
        'staff_id' => (string) $staff->id, 'amount' => $amount, 'date' => today()->toDateString(), 'note' => '', 'lines' => [['money_account_id' => MoneyAccount::query()->orderBy('id')->value('id'), 'amount' => '']],
    ], true);
}

/**
 * The sale of golden step 3 as typed: 5,00,000, down 2,00,000, interest 30,000, 12 months.
 *
 * @param  array<string, mixed>  $data
 * @return array<string, mixed>
 */
function saleForm(CngUnit $unit, array $data = []): array
{
    return [...[
        'date' => today()->toDateString(), 'cng_unit_id' => (string) $unit->id, 'customer_id' => $data['customer_id'] ?? (string) Customer::factory()->create()->id, 'new_customer' => null,
        'sale_price' => '500000', 'discount_type' => '', 'discount_value' => '', 'down_payment' => '200000', 'lines' => [['money_account_id' => MoneyAccount::query()->orderBy('id')->value('id'), 'amount' => '']],
        'months' => '12', 'interest_rate' => '10', 'interest_total' => '30000', 'first_due_date' => today()->addMonthNoOverflow()->toDateString(), 'note' => '',
    ], ...$data];
}

/**
 * @param  array<string, mixed>  $data
 */
function sellCng(CngUnit $unit, array $data = [], bool $acceptBelowCost = true): Contract
{
    return app(SellCng::class)->handle((string) Str::uuid(), saleForm($unit, $data), $acceptBelowCost);
}

/**
 * Golden steps 1 to 3 on one day: 10,00,000 capital, a CNG for 4,50,000 in all, sold on kisti.
 */
function goldenSale(): Contract
{
    recordMoney('owner_in', '1000000', ['date' => '2026-12-01']);

    return sellCng(buyCng([cngRow(['price' => '440000', 'carrying' => '10000'])], ['paid_now' => '300000'])->units->sole());
}

/**
 * @param  array<string, mixed>  $data  date, lines
 */
function receiveKisti(Contract $contract, string $amount, array $data = []): CustomerPayment
{
    $lines = $data['lines'] ?? [['money_account_id' => MoneyAccount::query()->orderBy('id')->value('id'), 'amount' => '']];
    app(ReceivePayment::class)->handle((string) Str::uuid(), $contract->customer_id, $data['date'] ?? today()->toDateString(), [$contract->id => $amount], $lines);

    return CustomerPayment::query()->latest('id')->firstOrFail();
}

/**
 * Settle, maf, late fee, new kisti dates or CNG ferot.
 *
 * @param  class-string<ContractChange>  $change
 * @param  array<string, mixed>  $data
 */
function changeContract(string $change, Contract $contract, array $data, bool $acceptBelowZero = true): Model
{
    $line = [['money_account_id' => MoneyAccount::query()->orderBy('id')->value('id'), 'amount' => '']];

    return app($change)->handle((string) Str::uuid(), $contract->id, ['date' => today()->toDateString(), 'reason' => 'কারণ', 'lines' => $line, ...$data], $acceptBelowZero);
}

/**
 * Change a document, or delete it with null, the way the owner does after seeing the preview.
 *
 * @param  class-string<DocumentCorrection>  $correction
 * @param  array<string, mixed>|null  $data
 */
function correctDocument(string $correction, Model $document, ?array $data): Model
{
    $seen = app($correction)->preview($document->getKey(), $data, 'ভুল')->lastOperationId;

    return app($correction)->handle((string) Str::uuid(), $seen, $document->getKey(), $data, 'ভুল');
}

/**
 * Every balance in the books, per account and per customer or supplier.
 *
 * @return array<string, string>
 */
function bookBalances(): array
{
    return DB::table('journal_lines')->join('accounts', 'accounts.id', '=', 'account_id')
        ->groupByRaw('code, customer_id, supplier_id')->havingRaw('sum(debit - credit) <> 0')
        ->orderByRaw('code, customer_id, supplier_id')
        ->selectRaw("concat_ws('/', code, customer_id, supplier_id) as name, sum(debit - credit)::text as balance")
        ->pluck('balance', 'name')->all();
}

// Tap the button of the question that is on the screen now.
Testable::macro('confirmNow', fn (): Testable => $this->call('confirmed', (string) $this->get('confirmToken')));
Testable::macro('confirmPreviewNow', fn (): Testable => $this->call('confirmPreview', $this->get('correctionId')));

/**
 * @param  array<string, mixed>  $data
 * @return array<string, mixed>
 */
function lendingForm(?Borrower $borrower, string $amount, array $data = []): array
{
    return [...[
        'borrower_id' => (string) $borrower?->id, 'new_borrower' => null, 'description' => '', 'amount' => $amount, 'already_running' => false, 'date' => today()->toDateString(), 'return_date' => '',
        'interest_type' => 'none', 'interest_value' => '', 'note' => '', 'lines' => [['money_account_id' => MoneyAccount::query()->orderBy('id')->value('id'), 'amount' => '']],
    ], ...$data];
}

/** @param array<string, mixed> $data */
function lendMoney(?Borrower $borrower, string $amount, array $data = [], bool $acceptBelowZero = true): Lending
{
    return app(LendMoney::class)->handle((string) Str::uuid(), lendingForm($borrower, $amount, $data), $acceptBelowZero);
}

/**
 * @param  array<string, mixed>  $data
 * @return array<string, mixed>
 */
function moneyBackForm(Lending $lending, string $amount, string $principal, string $interest, array $data = []): array
{
    return [...[
        'lending_id' => (string) $lending->id, 'amount' => $amount, 'principal' => $principal, 'interest' => $interest, 'date' => today()->toDateString(), 'note' => '',
        'lines' => [['money_account_id' => MoneyAccount::query()->orderBy('id')->value('id'), 'amount' => '']],
    ], ...$data];
}

/** @param array<string, mixed> $data */
function receiveLending(Lending $lending, string $amount, string $principal, string $interest, array $data = []): LendingCollection
{
    return app(ReceiveLending::class)->handle((string) Str::uuid(), moneyBackForm($lending, $amount, $principal, $interest, $data));
}

/**
 * @param  array<string, mixed>  $data
 * @return array<string, mixed>
 */
function loanForm(string $amount, array $data = []): array
{
    return [...[
        'name' => 'Bank loan', 'lender' => 'BRAC Bank', 'kind' => 'term', 'already_running' => '0', 'amount' => $amount, 'date' => today()->toDateString(), 'owed_on' => today()->toDateString(),
        'approved_amount' => '', 'interest_rate' => '', 'reference' => '', 'end_date' => '', 'note' => '',
        'installments' => '', 'installment_amount' => '', 'every_months' => '1', 'first_due_date' => '',
        'lines' => [['money_account_id' => MoneyAccount::query()->orderBy('id')->value('id'), 'amount' => '']],
    ], ...$data];
}

/** @param array<string, mixed> $data */
function addLoan(string $amount, array $data = []): Loan
{
    return app(AddLoan::class)->handle((string) Str::uuid(), loanForm($amount, $data));
}

/**
 * Without a split, everything paid back is principal.
 *
 * @param  array<string, mixed>  $data
 * @return array<string, mixed>
 */
function loanEntryForm(string $amount, array $data = []): array
{
    return [...[
        'amount' => $amount, 'principal' => $amount, 'interest' => '0', 'date' => today()->toDateString(), 'note' => '',
        'lines' => [['money_account_id' => MoneyAccount::query()->orderBy('id')->value('id'), 'amount' => '']],
    ], ...$data];
}

/** @param array<string, mixed> $data */
function loanEntry(LoanEntryType $type, Loan $loan, string $amount, array $data = [], bool $acceptBelowZero = true): LoanEntry
{
    return app(SaveLoanEntry::class)->handle((string) Str::uuid(), $type, $loan->id, loanEntryForm($amount, $data), $acceptBelowZero);
}
