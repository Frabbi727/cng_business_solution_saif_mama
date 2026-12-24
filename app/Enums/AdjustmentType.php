<?php

namespace App\Enums;

enum AdjustmentType: string
{
    /** Maf: the customer does not have to pay this. */
    case Waiver = 'waiver';

    /** A late fee. */
    case Charge = 'charge';

    public function label(): string
    {
        return __('enums.adjustment_type.'.$this->value);
    }
}
