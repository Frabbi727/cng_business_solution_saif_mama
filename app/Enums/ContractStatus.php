<?php

namespace App\Enums;

enum ContractStatus: string
{
    case Active = 'active';
    case Closed = 'closed';
    case Returned = 'returned';
    case Cancelled = 'cancelled';

    public function label(): string
    {
        return __('enums.contract_status.'.$this->value);
    }

    /**
     * The colour of its badge.
     */
    public function tone(): string
    {
        return match ($this) {
            self::Active => 'warn',
            self::Closed => 'good',
            self::Returned => 'quiet',
            self::Cancelled => 'bad',
        };
    }
}
