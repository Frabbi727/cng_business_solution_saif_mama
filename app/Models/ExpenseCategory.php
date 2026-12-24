<?php

namespace App\Models;

use App\Enums\AccountType;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Each category has its own account in the books, with the same name.
 */
class ExpenseCategory extends ListItem
{
    /**
     * @var array<string, mixed>
     */
    protected $attributes = ['is_system' => false];

    protected static function booted(): void
    {
        static::creating(function (self $category): void {
            $category->account_id = Account::addInRange(6000, 6899, $category->name, AccountType::Expense)->id;
        });

        static::updated(function (self $category): void {
            if ($category->wasChanged('name')) {
                $category->account->update(['name' => $category->name]);
            }
        });

        static::deleted(fn (self $category) => $category->account->delete());
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [...parent::casts(), 'is_system' => 'boolean'];
    }

    /**
     * The category used for transfer fees.
     */
    public static function bankCharge(): self
    {
        return self::query()->where('is_system', true)->sole();
    }

    public function isProtected(): bool
    {
        return $this->is_system;
    }

    /**
     * @return BelongsTo<Account, $this>
     */
    public function account(): BelongsTo
    {
        return $this->belongsTo(Account::class);
    }

    /**
     * The account in the books, which never changes. Looked up once per request.
     */
    public static function bankChargeAccount(): Account
    {
        return once(fn (): Account => self::bankCharge()->account);
    }
}
