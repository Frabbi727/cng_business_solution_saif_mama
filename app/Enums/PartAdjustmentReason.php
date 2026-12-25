<?php

namespace App\Enums;

/**
 * Why stock changed without a purchase or a sale.
 */
enum PartAdjustmentReason: string
{
    case Count = 'count';
    case Damage = 'damage';

    public function label(): string
    {
        return __('enums.part_adjustment_reason.'.$this->value);
    }
}
