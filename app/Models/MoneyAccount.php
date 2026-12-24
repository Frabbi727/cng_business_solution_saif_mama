<?php

namespace App\Models;

use App\Enums\AccountType;
use App\Enums\MoneyAccountType;
use App\Services\LedgerService;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A place where the shop keeps money. It has its own account in the books, with the same name.
 */
class MoneyAccount extends Model
{
    protected $guarded = ['id'];

    protected static function booted(): void
    {
        static::creating(function (self $moneyAccount): void {
            $moneyAccount->account_id = Account::addInRange(1000, 1099, $moneyAccount->name, AccountType::Asset)->id;
        });

        static::updated(function (self $moneyAccount): void {
            if ($moneyAccount->wasChanged('name')) {
                $moneyAccount->account->update(['name' => $moneyAccount->name]);
            }
        });
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['type' => MoneyAccountType::class, 'is_active' => 'boolean'];
    }

    /**
     * @param  Builder<static>  $query
     */
    #[Scope]
    protected function active(Builder $query): void
    {
        $query->where('is_active', true);
    }

    /**
     * Accounts that are on, and any other that holds money, for example after an old entry was corrected.
     *
     * @param  Builder<static>  $query
     */
    #[Scope]
    protected function inUse(Builder $query): void
    {
        $query->where(fn (Builder $query) => $query->where('is_active', true)->orWhereRaw(
            'exists (select 1 from journal_lines where journal_lines.account_id = money_accounts.account_id having sum(debit - credit) <> 0)',
        ));
    }

    /**
     * @return BelongsTo<Account, $this>
     */
    public function account(): BelongsTo
    {
        return $this->belongsTo(Account::class);
    }

    public function balance(?CarbonImmutable $asOf = null): string
    {
        return app(LedgerService::class)->balance($this->account, $asOf);
    }

    /**
     * The account in the books, which never changes. Looked up once per request.
     */
    public static function ledgerAccount(int $id): Account
    {
        return once(fn (): Account => self::query()->with('account')->findOrFail($id)->account);
    }
}
