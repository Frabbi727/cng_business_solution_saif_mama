<?php

namespace App\Enums;

enum LoanKind: string
{
    case Term = 'term';
    case Cc = 'cc';
    case Business = 'business';
    case Other = 'other';

    public function label(): string
    {
        return __('enums.loan_kind.'.$this->value);
    }

    /**
     * @return array<string, string>
     */
    public static function options(): array
    {
        return collect(self::cases())->mapWithKeys(fn (self $kind): array => [$kind->value => $kind->label()])->all();
    }
}
