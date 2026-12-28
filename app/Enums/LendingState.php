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
    /** Nothing is out any more, but the rest was let go. */
    case Waived = 'waived';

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
            self::Out, self::Waived => 'quiet',
            self::Overdue => 'bad',
            self::Returned => 'good',
        };
    }
}
