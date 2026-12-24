<?php

namespace App\Enums;

enum MoneyAccountType: string
{
    case Cash = 'cash';
    case Bank = 'bank';
    case Mobile = 'mobile';

    public function label(): string
    {
        return __('enums.money_account_type.'.$this->value);
    }
}
