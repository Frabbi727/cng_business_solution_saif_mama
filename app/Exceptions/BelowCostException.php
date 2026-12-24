<?php

namespace App\Exceptions;

use App\Support\Money;
use Exception;

/**
 * A CNG would be sold for less than it cost, and the owner has not agreed yet. Never show it to a salesman.
 */
class BelowCostException extends Exception
{
    public function __construct(private string $shortfall)
    {
        parent::__construct('The price is below cost.');
    }

    public function question(): string
    {
        return __('cng.below_cost_by', ['amount' => Money::format($this->shortfall)]);
    }
}
