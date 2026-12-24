<?php

namespace App\Support;

/**
 * Bangladeshi mobile numbers, always kept as 01XXXXXXXXX.
 */
class PhoneNumber
{
    public const PATTERN = '/^01[3-9]\d{8}$/D';

    public static function normalize(string $phone): string
    {
        $digits = preg_replace('/\D/', '', Digits::western($phone));

        return preg_replace('/^(?:00)?(?:880?)?(?=1\d{9}$)/', '0', $digits);
    }

    public static function isValid(string $phone): bool
    {
        return preg_match(self::PATTERN, $phone) === 1;
    }
}
