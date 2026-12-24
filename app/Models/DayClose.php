<?php

namespace App\Models;

use App\Enums\AccountCode;
use App\Ledger\EntryDraft;
use App\Ledger\EntryLine;
use App\Ledger\HasEntries;
use App\Support\Money;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * The end of a trading day. The counted money is the truth, and any difference is posted as short or over.
 */
class DayClose extends Model implements HasEntries
{
    protected $guarded = ['id'];

    /**
     * @var array<string, mixed>
     */
    protected $attributes = ['reopened_at' => null, 'corrected_at' => null];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'date' => 'immutable_date',
            'closed_at' => 'immutable_datetime',
            'corrected_at' => 'immutable_datetime',
            'reopened_at' => 'immutable_datetime',
        ];
    }

    /**
     * Closes that were not reopened.
     *
     * @param  Builder<static>  $query
     */
    #[Scope]
    protected function standing(Builder $query): void
    {
        $query->whereNull('reopened_at');
    }

    /**
     * @return HasMany<DayCloseCount, $this>
     */
    public function counts(): HasMany
    {
        return $this->hasMany(DayCloseCount::class)->orderBy('money_account_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function closer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'closed_by');
    }

    public function entryDrafts(): array
    {
        if ($this->reopened_at !== null) {
            return [];
        }

        $shortOrOver = Account::fixed(AccountCode::CashShortOver);
        $lines = [];

        foreach ($this->loadMissing('counts.moneyAccount.account')->counts as $count) {
            $money = $count->moneyAccount->account;
            $isOver = Money::compare($count->difference, '0') > 0;
            $amount = $isOver ? $count->difference : Money::negate($count->difference);
            array_push($lines, EntryLine::debit($isOver ? $money : $shortOrOver, $amount), EntryLine::credit($isOver ? $shortOrOver : $money, $amount));
        }

        $draft = new EntryDraft('day_close', $this->date, $lines);

        return $draft->lines === [] ? [] : [$draft];
    }

    public function entryTitle(): string
    {
        return __('accounts.6920');
    }

    public function entryDetail(): ?string
    {
        return __('menu.money_day_close');
    }

    /**
     * The counts as the activity log keeps them.
     *
     * @return list<array{name: string, expected: string, counted: string, difference: string}>
     */
    public function logCounts(): array
    {
        return $this->loadMissing('counts.moneyAccount')->counts->map(fn (DayCloseCount $count): array => [
            'name' => $count->moneyAccount->name, ...$count->only(['expected', 'counted', 'difference']),
        ])->all();
    }

    public static function entryRelations(): array
    {
        return ['counts.moneyAccount.account'];
    }
}
