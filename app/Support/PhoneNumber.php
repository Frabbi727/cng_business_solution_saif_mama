<?php

namespace App\Support;

/**
 * Bangladeshi mobile numbers, always kept as 01XXXXXXXXX.
 */
class PhoneNumber
{
    public const PATTERN = '/^01[3-9]\d{8}$/D';

    private const BANGLA_DIGITS = ['০' => '0', '১' => '1', '২' => '2', '৩' => '3', '৪' => '4', '৫' => '5', '৬' => '6', '৭' => '7', '৮' => '8', '৯' => '9'];

    public static function normalize(string $phone): string
    {
        $digits = preg_replace('/\D/', '', strtr($phone, self::BANGLA_DIGITS));

        return preg_replace('/^(?:00)?(?:880?)?(?=1\d{9}$)/', '0', $digits);
    }

    public static function isValid(string $phone): bool
    {
        return preg_match(self::PATTERN, $phone) === 1;
    }
}
