<?php

namespace App\Models;

use App\Support\LoanSchedule;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * The installments agreed for a loan from one day on. A change adds a new plan, so the old one can still be read.
 */
class LoanPlan extends Model
{
    protected $guarded = ['id'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'starts_on' => 'immutable_date', 'principal' => 'decimal:2', 'interest_rate' => 'decimal:2', 'installments' => 'integer',
            'installment_amount' => 'decimal:2', 'every_months' => 'integer', 'first_due_date' => 'immutable_date',
        ];
    }

    /**
     * @return BelongsTo<Loan, $this>
     */
    public function loan(): BelongsTo
    {
        return $this->belongsTo(Loan::class);
    }

    /**
     * @return list<array{number: int, due_date: string, amount: string, principal: string, interest: string}>
     */
    public function rows(): array
    {
        return LoanSchedule::build($this->principal, $this->installments, $this->installment_amount, $this->every_months, $this->first_due_date, $this->interest_rate, $this->starts_on);
    }
}
