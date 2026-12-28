<?php

namespace App\Models;

use App\Enums\LoanKind;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * Money the shop borrowed. What is owed is always added up from its entries.
 */
class Loan extends Model
{
    protected $guarded = ['id'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'kind' => LoanKind::class, 'date' => 'immutable_date', 'approved_amount' => 'decimal:2', 'interest_rate' => 'decimal:2',
            'end_date' => 'immutable_date', 'closed_at' => 'immutable_datetime', 'deleted_at' => 'immutable_datetime',
        ];
    }

    /**
     * Loans that were not deleted.
     *
     * @param  Builder<static>  $query
     */
    #[Scope]
    protected function listed(Builder $query): void
    {
        $query->whereNull('deleted_at');
    }

    public function resolveRouteBinding($value, $field = null): ?Model
    {
        return ctype_digit((string) $value) && strlen((string) $value) < 19 ? static::query()->listed()->find((int) $value) : null;
    }

    public function isCc(): bool
    {
        return $this->kind === LoanKind::Cc;
    }

    /**
     * @return HasMany<LoanEntry, $this>
     */
    public function entries(): HasMany
    {
        return $this->hasMany(LoanEntry::class);
    }

    /**
     * @return HasMany<LoanEntry, $this>
     */
    public function standingEntries(): HasMany
    {
        return $this->entries()->standing()->orderBy('date')->orderBy('id');
    }

    /**
     * @return HasMany<LoanPlan, $this>
     */
    public function plans(): HasMany
    {
        return $this->hasMany(LoanPlan::class);
    }

    /**
     * The plan that counts now.
     *
     * @return HasOne<LoanPlan, $this>
     */
    public function plan(): HasOne
    {
        return $this->hasOne(LoanPlan::class)->latestOfMany();
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
