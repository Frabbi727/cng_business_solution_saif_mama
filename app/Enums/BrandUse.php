<?php

namespace App\Enums;

enum BrandUse: string
{
    case Cng = 'cng';
    case Parts = 'parts';
    case Both = 'both';

    public function label(): string
    {
        return __('enums.brand_use.'.$this->value);
    }
}
