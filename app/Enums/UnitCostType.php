<?php

namespace App\Enums;

/**
 * What was spent on a CNG after it was bought.
 */
enum UnitCostType: string
{
    case Decoration = 'decoration';
    case Carrying = 'carrying';
    case Other = 'other';

    public function label(): string
    {
        return __($this->labelKey());
    }

    public function labelKey(): string
    {
        return 'enums.cng_unit_cost_type.'.$this->value;
    }
}
