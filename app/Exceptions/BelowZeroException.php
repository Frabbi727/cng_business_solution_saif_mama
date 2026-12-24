<?php

namespace App\Exceptions;

use RuntimeException;

/**
 * Saving would leave these money accounts below zero on some day. Ask the owner, then save again with their agreement.
 */
class BelowZeroException extends RuntimeException
{
    /**
     * @param  list<string>  $accountNames
     */
    public function __construct(public readonly array $accountNames)
    {
        parent::__construct('Below zero: '.implode(', ', $accountNames));
    }
}
