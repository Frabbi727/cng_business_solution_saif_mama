<?php

namespace App\Enums;

enum InterestMode: string
{
    case PerYear = 'per_year';
    case WholeContract = 'whole_contract';
    case Manual = 'manual';

    public function label(): string
    {
        return __('enums.interest_mode.'.$this->value);
    }
}
