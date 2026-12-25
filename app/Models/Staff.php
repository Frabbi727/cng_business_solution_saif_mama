<?php

namespace App\Models;

/**
 * Someone who works in the shop. This is not a login.
 *
 * @property ?string $phone
 */
class Staff extends Person
{
    protected $table = 'staff';
}
