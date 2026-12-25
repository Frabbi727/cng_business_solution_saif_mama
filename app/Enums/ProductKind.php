<?php

namespace App\Enums;

/**
 * Mobil is every fluid: engine oil, gear oil, brake oil, coolant and grease. Spare parts are optional.
 */
enum ProductKind: string
{
    case Mobil = 'mobil';
    case Spare = 'spare';

    public function label(): string
    {
        return __("enums.product_kind.{$this->value}");
    }

    /**
     * For a tab, where the full name is too long.
     */
    public function shortLabel(): string
    {
        return __("enums.product_kind_short.{$this->value}");
    }
}
