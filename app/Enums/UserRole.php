<?php

namespace App\Enums;

enum UserRole: string
{
    case SuperAdmin = 'super_admin';
    case Salesman = 'salesman';

    public function label(): string
    {
        return __('enums.user_role.'.$this->value);
    }
}
