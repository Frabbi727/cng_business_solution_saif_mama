<?php

namespace App\Exceptions;

use App\Models\Operation;
use RuntimeException;

/**
 * This request was already saved, but with other values than it carries now.
 */
class RequestAlreadySavedException extends RuntimeException
{
    public function __construct(public readonly Operation $operation)
    {
        parent::__construct("Operation {$operation->id} was saved with other values.");
    }
}
