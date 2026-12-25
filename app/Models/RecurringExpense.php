<?php

namespace App\Models;

use App\Enums\Division;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * An expense that comes back every month, such as rent or a salary. The owner enters it each month with one tap.
 */
class RecurringExpense extends Model
{
    protected $guarded = ['id'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['division' => Division::class, 'amount' => 'decimal:2', 'starts_on' => 'immutable_date', 'ends_on' => 'immutable_date'];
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
     * @return HasMany<Expense, $this>
     */
    public function expenses(): HasMany
    {
        return $this->hasMany(Expense::class);
    }

    /**
     * Those that belong to a month, given by its first day.
     *
     * @param  Builder<static>  $query
     */
    #[Scope]
    protected function inMonth(Builder $query, CarbonImmutable $month): void
    {
        $query->where('starts_on', '<=', $month->toDateString())->where(fn (Builder $query) => $query->whereNull('ends_on')->orWhere('ends_on', '>=', $month->toDateString()));
    }

    /**
     * Those not entered yet for a month.
     *
     * @param  Builder<static>  $query
     */
    #[Scope]
    protected function missingIn(Builder $query, CarbonImmutable $month): void
    {
        $query->inMonth($month)->whereDoesntHave('expenses', fn (Builder $expenses) => $expenses->standing()->where('period', $month->toDateString()));
    }

    /**
     * The day it falls on in a month. Day 31 is the last day of a short month.
     */
    public function dueOn(CarbonImmutable $month): CarbonImmutable
    {
        return $month->setDay(min($this->day_of_month, $month->daysInMonth));
    }

    /**
     * @return array<string, string>
     */
    public function logValues(): array
    {
        $this->load(['category', 'staff']);

        return array_filter([
            'name' => $this->name,
            'expense_category' => $this->category->name,
            'division' => $this->division->value,
            'amount' => $this->amount,
            'staff' => $this->staff?->name,
            'day_of_month' => (string) $this->day_of_month,
            'starts_on' => $this->starts_on->format('m/Y'),
            'ends_on' => $this->ends_on?->format('m/Y'),
        ], fn (?string $value): bool => $value !== null);
    }
}
