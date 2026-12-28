<?php

namespace App\Enums;

/**
 * How far a loan is. Worked out from its records, never saved.
 */
enum LoanState: string
{
    case Active = 'active';
    case Overdue = 'overdue';
    case Completed = 'completed';

    public function label(): string
    {
        return __('enums.loan_state.'.$this->value);
    }

    /**
     * The tone of its badge.
     */
    public function tone(): string
    {
        return match ($this) {
            self::Active => 'quiet',
            self::Overdue => 'bad',
            self::Completed => 'good',
        };
    }
}
