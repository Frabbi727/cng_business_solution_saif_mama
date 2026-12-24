<?php

namespace App\Enums;

enum DiscountType: string
{
    case Flat = 'flat';
    case Percent = 'percent';

    public function label(): string
    {
        return __('enums.discount_type.'.$this->value);
    }
}
