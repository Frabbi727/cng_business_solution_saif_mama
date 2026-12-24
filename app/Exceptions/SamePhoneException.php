<?php

namespace App\Exceptions;

use Exception;

/**
 * Another customer has this phone number. The user decides whether that is right.
 */
class SamePhoneException extends Exception
{
    /**
     * @param  list<string>  $names
     */
    public function __construct(private array $names)
    {
        parent::__construct('Another customer has this phone number.');
    }

    public function question(): string
    {
        return __('people.confirm_same_phone', ['names' => implode(', ', $this->names)]);
    }
}
