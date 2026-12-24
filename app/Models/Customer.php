<?php

namespace App\Models;

/**
 * @property string $phone
 * @property string $nid
 */
class Customer extends Person
{
    protected function numberColumns(): array
    {
        return ['phone', 'nid'];
    }
}
