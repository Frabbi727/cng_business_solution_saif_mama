<?php

namespace App\Models;

use App\Enums\AccountCode;
use App\Enums\MoneyEntryType;
use App\Ledger\EntryDraft;
use App\Ledger\EntryLine;
use App\Ledger\HasEntries;
use App\Support\Money;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Validation\ValidationException;

/**
 * Money that is not a sale, purchase or expense: owner money, transfers, deposits and other income.
 */
class MoneyEntry extends Model implements HasEntries
{
    protected $guarded = ['id'];

    /**
     * @var array<string, mixed>
     */
    protected $attributes = ['fee' => '0.00', 'to_money_account_id' => null, 'note' => null, 'cancelled_at' => null];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'type' => MoneyEntryType::class,
            'date' => 'immutable_date',
            'amount' => 'decimal:2',
            'fee' => 'decimal:2',
            'cancelled_at' => 'immutable_datetime',
        ];
    }

    /**
     * @return BelongsTo<MoneyAccount, $this>
     */
    public function moneyAccount(): BelongsTo
    {
        return $this->belongsTo(MoneyAccount::class);
    }

    /**
     * @return BelongsTo<MoneyAccount, $this>
     */
    public function toMoneyAccount(): BelongsTo
    {
        return $this->belongsTo(MoneyAccount::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function canceller(): BelongsTo
    {
        return $this->belongsTo(User::class, 'cancelled_by');
    }

    /**
     * @throws ValidationException
     */
    public function refuseIfCancelled(): void
    {
        if ($this->isCancelled()) {
            throw ValidationException::withMessages(['item' => __('money.already_deleted')]);
        }
    }

    public function isCancelled(): bool
    {
        return $this->cancelled_at !== null;
    }

    public function entryDrafts(): array
    {
        if ($this->isCancelled()) {
            return [];
        }

        $money = MoneyAccount::ledgerAccount($this->money_account_id);
        $comesIn = fn (AccountCode $from): array => [EntryLine::debit($money, $this->amount), EntryLine::credit(Account::fixed($from), $this->amount)];
        $goesOut = fn (AccountCode $to): array => [EntryLine::debit(Account::fixed($to), $this->amount), EntryLine::credit($money, $this->amount)];

        $lines = match ($this->type) {
            MoneyEntryType::OwnerIn => $comesIn(AccountCode::OwnerCapital),
            MoneyEntryType::OwnerOut => $goesOut(AccountCode::OwnerDrawings),
            MoneyEntryType::DepositPaid => $goesOut(AccountCode::SecurityDeposit),
            MoneyEntryType::DepositBack => $comesIn(AccountCode::SecurityDeposit),
            MoneyEntryType::OtherIncome => $comesIn(AccountCode::OtherIncome),
            MoneyEntryType::Transfer => [
                EntryLine::debit(MoneyAccount::ledgerAccount($this->to_money_account_id), $this->amount),
                EntryLine::debit(ExpenseCategory::bankChargeAccount(), $this->fee),
                EntryLine::credit($money, Money::add($this->amount, $this->fee)),
            ],
        };

        return [new EntryDraft($this->type->value, CarbonImmutable::parse($this->date), $lines)];
    }

    /**
     * The entry as the activity log keeps it, with names instead of ids.
     *
     * @return array<string, string>
     */
    public function logValues(): array
    {
        return array_filter([
            'type' => $this->type->value,
            'date' => $this->date->toDateString(),
            'money_account' => MoneyAccount::query()->find($this->money_account_id)?->name,
            'to_money_account' => $this->to_money_account_id === null ? null : MoneyAccount::query()->find($this->to_money_account_id)?->name,
            'amount' => $this->amount,
            'fee' => Money::isZero($this->fee) ? null : $this->fee,
            'note' => $this->note,
        ], fn (?string $value): bool => $value !== null);
    }

    /**
     * @return array{type: string, amount: string}
     */
    public function logSummary(): array
    {
        return ['type' => 'trans:'.$this->type->labelKey(), 'amount' => Money::format($this->amount)];
    }

    public function entryTitle(): string
    {
        return $this->type->label();
    }

    /**
     * Needs both money accounts loaded.
     */
    public function entryDetail(): ?string
    {
        return collect([
            $this->toMoneyAccount === null ? $this->moneyAccount->name : $this->moneyAccount->name.' → '.$this->toMoneyAccount->name,
            Money::isZero($this->fee) ? null : __('money.fee_of', ['fee' => Money::format($this->fee)]),
            $this->note,
        ])->filter()->join(', ');
    }

    public static function entryRelations(): array
    {
        return [];
    }
}
