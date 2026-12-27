<?php

namespace App\Enums;

/**
 * How far a lending is. Worked out from its records, never saved.
 */
enum LendingState: string
{
    case Out = 'out';
    case Overdue = 'overdue';
    case Returned = 'returned';

    public function label(): string
    {
        return __('enums.lending_state.'.$this->value);
    }

    /**
     * The tone of its badge.
     */
    public function tone(): string
    {
        return match ($this) {
            self::Out => 'quiet',
            self::Overdue => 'bad',
            self::Returned => 'good',
        };
    }
}
