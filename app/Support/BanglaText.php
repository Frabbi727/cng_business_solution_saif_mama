<?php

namespace App\Support;

use Normalizer;

/**
 * Bangla letters such as ড় and য় can be typed as one or two characters. Saved names and searches use one form.
 */
class BanglaText
{
    public static function normalize(string $text): string
    {
        return Normalizer::normalize($text, Normalizer::FORM_C) ?: $text;
    }
}
