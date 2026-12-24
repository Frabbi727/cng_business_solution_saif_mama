<?php

namespace App\Models;

use App\Enums\AccountCode;
use App\Enums\Division;
use App\Ledger\Document;
use App\Ledger\EntryLine;
use App\Models\Concerns\CanBeCancelled;
use App\Models\Concerns\HasPaymentLines;
use App\Support\Money;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Something that happened on a contract after the sale. ContractReplay goes through them in order.
 *
 * @property int $sequence
 */
abstract class ContractEvent extends Model implements Document
{
    use CanBeCancelled, HasPaymentLines;

    protected $guarded = ['id'];

    /**
     * @return BelongsTo<Contract, $this>
     */
    public function contract(): BelongsTo
    {
        return $this->belongsTo(Contract::class);
    }

    public static function entryRelations(): array
    {
        return ['contract', 'paymentLines'];
    }

    /**
     * The amount to show for this event in a list.
     */
    abstract public function shownAmount(): string;

    /**
     * Whether only the owner may see the note, because it is their reason for a decision.
     */
    public function hasPrivateNote(): bool
    {
        return true;
    }

    /**
     * Whether only the owner may see the amount, because it is a cost.
     */
    public function hasPrivateAmount(): bool
    {
        return false;
    }

    public function entryDetail(): ?string
    {
        return collect([$this->contract->contract_no, $this->contract->customer->name, $this->note])->filter()->join(', ');
    }

    public function correctionUrl(): string
    {
        return route('cng.events.edit', [$this->getMorphClass(), $this->id]);
    }

    public function logSummary(): array
    {
        return ['type' => 'trans:enums.item_type.'.$this->getMorphClass(), 'name' => (string) $this->contract()->value('contract_no'), 'amount' => Money::format($this->shownAmount())];
    }

    /**
     * @param  array<string, ?string>  $values
     * @return array<string, string>
     */
    protected function withoutEmpty(array $values): array
    {
        return array_filter([
            'contract_no' => $this->contract()->value('contract_no'),
            'date' => $this->date->toDateString(),
            ...$values,
            'note' => $this->note,
        ], fn (?string $value): bool => $value !== null);
    }

    protected function debit(AccountCode $code, string $amount): EntryLine
    {
        return EntryLine::debit(Account::fixed($code), $amount, Division::Cng, customerId: $this->partyOf($code));
    }

    protected function credit(AccountCode $code, string $amount): EntryLine
    {
        return EntryLine::credit(Account::fixed($code), $amount, Division::Cng, customerId: $this->partyOf($code));
    }

    private function partyOf(AccountCode $code): ?int
    {
        return $code === AccountCode::CustomerBaki ? $this->contract->customer_id : null;
    }
}
