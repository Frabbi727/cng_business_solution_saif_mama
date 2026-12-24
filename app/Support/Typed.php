<?php

namespace App\Support;

/**
 * Reads one value of a submitted form. Anything that is not plain text counts as empty.
 */
class Typed
{
    public static function text(mixed $value): string
    {
        return is_string($value) || is_int($value) ? trim((string) $value) : '';
    }
}
