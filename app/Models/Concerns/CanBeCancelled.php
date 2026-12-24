<?php

namespace App\Models\Concerns;

use App\Models\User;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Validation\ValidationException;

/**
 * A document that is marked as deleted and never erased.
 */
trait CanBeCancelled
{
    /**
     * @return array<string, string>
     */
    protected function documentCasts(): array
    {
        return ['date' => 'immutable_date', 'cancelled_at' => 'immutable_datetime'];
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
     * Documents that are not deleted.
     *
     * @param  Builder<static>  $query
     */
    #[Scope]
    protected function standing(Builder $query): void
    {
        $query->whereNull($this->qualifyColumn('cancelled_at'));
    }

    public function isCancelled(): bool
    {
        return $this->cancelled_at !== null;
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
}
