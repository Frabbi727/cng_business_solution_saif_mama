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

/**
 * Something that happened to what a customer owes, after the sale.
 *
 * @property int $sequence
 */
abstract class BakiEvent extends Model implements Document
{
    use CanBeCancelled, HasPaymentLines;

    protected $guarded = ['id'];

    /**
     * What it is about.
     */
    abstract public function bill(): Contract|PartSale;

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

    protected function division(): Division
    {
        return $this->bill() instanceof PartSale ? Division::Parts : Division::Cng;
    }

    public function entryDetail(): ?string
    {
        return collect([$this->bill()->billNo(), $this->bill()->customer?->name, $this->note])->filter()->join(', ');
    }

    public function correctionUrl(): string
    {
        return route($this->bill() instanceof PartSale ? 'parts.events.edit' : 'cng.events.edit', [$this->getMorphClass(), $this->id]);
    }

    public function logSummary(): array
    {
        return ['type' => 'trans:enums.item_type.'.$this->getMorphClass(), 'name' => $this->bill()->billNo(), 'amount' => Money::format($this->shownAmount())];
    }

    /**
     * @param  array<string, ?string>  $values
     * @return array<string, string>
     */
    protected function withoutEmpty(array $values): array
    {
        return array_filter([
            $this->bill() instanceof PartSale ? 'sale_no' : 'contract_no' => $this->bill()->billNo(),
            'date' => $this->date->toDateString(),
            ...$values,
            'note' => $this->note,
        ], fn (?string $value): bool => $value !== null);
    }

    protected function debit(AccountCode $code, string $amount): EntryLine
    {
        return EntryLine::debit(Account::fixed($code), $amount, $this->division(), customerId: $this->partyOf($code));
    }

    protected function credit(AccountCode $code, string $amount): EntryLine
    {
        return EntryLine::credit(Account::fixed($code), $amount, $this->division(), customerId: $this->partyOf($code));
    }

    private function partyOf(AccountCode $code): ?int
    {
        return $code === AccountCode::CustomerBaki ? $this->bill()->customer_id : null;
    }
}
