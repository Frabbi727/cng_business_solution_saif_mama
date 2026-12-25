<?php

namespace App\Enums;

enum KistiState: string
{
    case Paid = 'paid';
    case Part = 'part';
    case Due = 'due';
    case Overdue = 'overdue';

    public function label(): string
    {
        return __('enums.kisti_state.'.$this->value);
    }

    /**
     * The colour of its badge.
     */
    public function tone(): string
    {
        return match ($this) {
            self::Paid => 'good',
            self::Part => 'warn',
            self::Due => 'quiet',
            self::Overdue => 'bad',
        };
    }
}
