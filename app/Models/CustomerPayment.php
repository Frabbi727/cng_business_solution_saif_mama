<?php

namespace App\Models;

use App\Enums\AccountCode;
use App\Enums\PaymentPurpose;
use App\Ledger\EntryDraft;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Money received from a customer, on one contract or one parts bill.
 */
class CustomerPayment extends ContractEvent
{
    /** ContractReplay works it out. A parts bill has no interest. */
    protected $attributes = ['interest_part' => '0.00'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [...$this->documentCasts(), 'amount' => 'decimal:2', 'interest_part' => 'decimal:2'];
    }

    /**
     * @return BelongsTo<PartSale, $this>
     */
    public function partSale(): BelongsTo
    {
        return $this->belongsTo(PartSale::class);
    }

    public function bill(): Contract|PartSale
    {
        return $this->part_sale_id === null ? $this->contract : $this->partSale;
    }

    public static function entryRelations(): array
    {
        return ['contract', 'partSale', 'paymentLines'];
    }

    public function shownAmount(): string
    {
        return $this->amount;
    }

    public function hasPrivateNote(): bool
    {
        return $this->settlement_id !== null;
    }

    public function entryDrafts(): array
    {
        return $this->isCancelled() ? [] : [new EntryDraft('payment', CarbonImmutable::parse($this->date), [
            ...$this->moneyIn(PaymentPurpose::Payment, $this->division()),
            $this->credit(AccountCode::CustomerBaki, $this->amount),
            $this->debit(AccountCode::UnearnedInterest, $this->interest_part),
            $this->credit(AccountCode::InterestIncome, $this->interest_part),
        ])];
    }

    public function entryTitle(): string
    {
        return __('enums.item_type.customer_payment').' '.$this->receipt_no;
    }

    public function logValues(): array
    {
        return $this->withoutEmpty(['receipt_no' => $this->receipt_no, 'amount' => $this->amount, 'money_account' => $this->linesInWords(PaymentPurpose::Payment)]);
    }
}
