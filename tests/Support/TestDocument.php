<?php

namespace Tests\Support;

use App\Enums\AccountCode;
use App\Ledger\EntryDraft;
use App\Ledger\EntryLine;
use App\Ledger\HasEntries;
use App\Models\Account;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A minimal business row: the owner puts money in, counted as a deposit.
 */
class TestDocument extends Model implements HasEntries
{
    public $timestamps = false;

    protected $guarded = [];

    public static function createTable(): void
    {
        Schema::create('test_documents', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('customer_id')->nullable();
            $table->unsignedBigInteger('supplier_id')->nullable();
            $table->boolean('is_credit')->default(false);
            $table->date('date');
            $table->decimal('amount', 14, 2);
            $table->decimal('credit_amount', 14, 2)->nullable();
            $table->boolean('cancelled')->default(false);
        });
    }

    public function getMorphClass(): string
    {
        return 'test_document';
    }

    public function entryDrafts(): array
    {
        if ($this->cancelled ?? false) {
            return [];
        }

        if ($this->customer_id ?? $this->supplier_id ?? null) {
            $account = Account::fixed($this->customer_id ? AccountCode::CustomerBaki : AccountCode::SupplierDena);
            $party = ['customerId' => $this->customer_id, 'supplierId' => $this->supplier_id];
            $capital = Account::fixed(AccountCode::OwnerCapital);

            return [new EntryDraft('test', CarbonImmutable::parse($this->date), $this->is_credit
                ? [EntryLine::debit($capital, $this->amount), EntryLine::credit($account, $this->amount, ...$party)]
                : [EntryLine::debit($account, $this->amount, ...$party), EntryLine::credit($capital, $this->amount)])];
        }

        return [new EntryDraft('test', CarbonImmutable::parse($this->date), [
            EntryLine::debit(Account::fixed(AccountCode::SecurityDeposit), $this->amount),
            EntryLine::credit(Account::fixed(AccountCode::OwnerCapital), $this->credit_amount ?? $this->amount),
            EntryLine::credit(Account::fixed(AccountCode::OtherIncome), '0.00'),
        ])];
    }

    public function entryTitle(): string
    {
        return 'Test';
    }

    public function entryDetail(): ?string
    {
        return null;
    }

    public static function entryRelations(): array
    {
        return [];
    }
}
