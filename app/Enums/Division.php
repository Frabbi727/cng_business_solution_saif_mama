<?php

namespace App\Enums;

enum Division: string
{
    case Cng = 'cng';
    case Parts = 'parts';
    case Common = 'common';

    public function label(): string
    {
        return __('enums.division.'.$this->value);
    }

    /**
     * @return array<string, string>
     */
    public static function options(): array
    {
        return collect([self::Common, self::Cng, self::Parts])->mapWithKeys(fn (self $division): array => [$division->value => $division->label()])->all();
    }
}
