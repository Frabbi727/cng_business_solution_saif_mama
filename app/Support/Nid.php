<?php

namespace App\Support;

/**
 * National ID numbers, always kept as 10, 13 or 17 digits.
 */
class Nid
{
    public const PATTERN = '/^(\d{10}|\d{13}|\d{17})$/D';

    /**
     * Western digits without spaces and dashes. Anything else stays, so a wrong NID is refused and not repaired.
     */
    public static function normalize(string $nid): string
    {
        return preg_replace('/[\s-]/', '', Digits::western($nid));
    }
}
