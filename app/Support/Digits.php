<?php

namespace App\Support;

class Digits
{
    private const BANGLA = ['০' => '0', '১' => '1', '২' => '2', '৩' => '3', '৪' => '4', '৫' => '5', '৬' => '6', '৭' => '7', '৮' => '8', '৯' => '9'];

    /**
     * The same text with Bangla digits written as 0 to 9.
     */
    public static function western(string $text): string
    {
        return strtr($text, self::BANGLA);
    }
}
