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
}
