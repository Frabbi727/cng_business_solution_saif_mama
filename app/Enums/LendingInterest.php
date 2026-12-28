<?php

namespace App\Enums;

/**
 * How the interest on money lent was agreed. A percentage is of the whole amount, once.
 */
enum LendingInterest: string
{
    case None = 'none';
    case Fixed = 'fixed';
    case Percent = 'percent';

    public function label(): string
    {
        return __('enums.lending_interest.'.$this->value);
    }
}
