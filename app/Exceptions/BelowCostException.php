<?php

namespace App\Exceptions;

use App\Support\Money;
use Exception;

/**
 * Something would be sold for less than it cost, and the owner has not agreed yet. Never show it to a salesman.
 */
class BelowCostException extends Exception
{
    /**
     * @param  string  $textKey  a text with :amount
     * @param  array<int, array{part_id: int, amount: string}>  $lines  the lines of a parts bill that are too cheap, by row
     */
    public function __construct(private string $shortfall, private string $textKey = 'cng.below_cost_by', public readonly array $lines = [])
    {
        parent::__construct('The price is below cost.');
    }

    public function question(): string
    {
        return __($this->textKey, ['amount' => Money::format($this->shortfall)]);
    }
}
