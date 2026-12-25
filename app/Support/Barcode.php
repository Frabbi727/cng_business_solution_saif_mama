<?php

namespace App\Support;

/**
 * Draws a code as a Code 39 barcode, which any scanner reads. A scanner sends capitals, and codes are looked up ignoring case.
 */
class Barcode
{
    /** The nine bars and spaces of each character, 1 for a wide one. */
    private const PATTERNS = [
        '0' => '000110100', '1' => '100100001', '2' => '001100001', '3' => '101100000', '4' => '000110001', '5' => '100110000', '6' => '001110000', '7' => '000100101',
        '8' => '100100100', '9' => '001100100', 'A' => '100001001', 'B' => '001001001', 'C' => '101001000', 'D' => '000011001', 'E' => '100011000', 'F' => '001011000',
        'G' => '000001101', 'H' => '100001100', 'I' => '001001100', 'J' => '000011100', 'K' => '100000011', 'L' => '001000011', 'M' => '101000010', 'N' => '000010011',
        'O' => '100010010', 'P' => '001010010', 'Q' => '000000111', 'R' => '100000110', 'S' => '001000110', 'T' => '000010110', 'U' => '110000001', 'V' => '011000001',
        'W' => '111000000', 'X' => '010010001', 'Y' => '110010000', 'Z' => '011010000', '-' => '010000101', '.' => '110000100', ' ' => '011000100', '$' => '010101000',
        '/' => '010100010', '+' => '010001010', '%' => '000101010', '*' => '010010100',
    ];

    /**
     * The widths of the bars and the spaces between them, in turn, starting with a bar.
     *
     * @return list<int>|null null when the code has a character that cannot be drawn
     */
    public static function bars(string $code): ?array
    {
        $bars = [];

        foreach (mb_str_split('*'.strtoupper($code).'*') as $character) {
            if ($code === '' || ! isset(self::PATTERNS[$character])) {
                return null;
            }

            $widths = array_map(fn (string $isWide): int => $isWide === '1' ? 3 : 1, str_split(self::PATTERNS[$character]));
            $bars = [...$bars, ...($bars === [] ? [] : [1]), ...$widths];
        }

        return $bars;
    }
}
