<?php

namespace App\Models;

use App\Enums\AccountCode;
use App\Enums\Division;
use App\Ledger\Document;
use App\Ledger\EntryDraft;
use App\Ledger\EntryLine;
use App\Models\Concerns\CanBeCancelled;
use App\Support\Money;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A cost of the shop, in the month it is for. It starts unpaid; money is always an ExpensePayment.
 */
class Expense extends Model implements Document
{
    use CanBeCancelled;

    protected $guarded = ['id'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [...$this->documentCasts(), 'division' => Division::class, 'period' => 'immutable_date', 'amount' => 'decimal:2', 'advance_used' => 'decimal:2'];
    }

    /**
     * @return BelongsTo<ExpenseCategory, $this>
     */
    public function category(): BelongsTo
    {
        return $this->belongsTo(ExpenseCategory::class, 'expense_category_id');
    }

    /**
     * @return BelongsTo<Staff, $this>
     */
    public function staff(): BelongsTo
    {
        return $this->belongsTo(Staff::class);
    }

    /**
     * @return HasMany<ExpensePayment, $this>
     */
    public function payments(): HasMany
    {
        return $this->hasMany(ExpensePayment::class)->orderBy('date')->orderBy('id');
    }

    /**
     * What has to be paid in money.
     */
    public function payable(): string
    {
        return Money::sub($this->amount, $this->advance_used);
    }

    public function entryDrafts(): array
    {
        return $this->isCancelled() ? [] : [new EntryDraft('expense', CarbonImmutable::parse($this->date), [
            EntryLine::debit($this->category->account, $this->amount, $this->division),
            ...($this->staff_id === null ? [] : [EntryLine::credit(Account::fixed(AccountCode::StaffAdvance), $this->advance_used, staffId: $this->staff_id)]),
            EntryLine::credit(Account::fixed(AccountCode::UnpaidBills), $this->payable()),
        ])];
    }

    public static function entryRelations(): array
    {
        return ['category.account'];
    }

    public function entryTitle(): string
    {
        return $this->category->name;
    }

    public function entryDetail(): ?string
    {
        return collect([$this->period->format('m/Y'), $this->staff?->name, $this->note])->filter()->join(', ');
    }

    public function correctionUrl(): string
    {
        return route('expenses.edit', $this);
    }

    public function logValues(): array
    {
        return array_filter([
            'date' => $this->date->toDateString(),
            'expense_category' => $this->category()->value('name'),
            'division' => $this->division->value,
            'period' => $this->period->format('m/Y'),
            'amount' => $this->amount,
            'staff' => $this->staff()->value('name'),
            'advance_used' => Money::isZero($this->advance_used) ? null : $this->advance_used,
            'note' => $this->note,
        ], fn (?string $value): bool => $value !== null);
    }

    public function logSummary(): array
    {
        return ['type' => 'trans:enums.item_type.expense', 'name' => $this->category()->value('name').' '.$this->period->format('m/Y'), 'amount' => Money::format($this->amount)];
    }
}
