<?php

namespace App\Enums;

enum UnitStatus: string
{
    case InStock = 'in_stock';
    case Sold = 'sold';
    case Cancelled = 'cancelled';

    public function label(): string
    {
        return __('enums.unit_status.'.$this->value);
    }
}
