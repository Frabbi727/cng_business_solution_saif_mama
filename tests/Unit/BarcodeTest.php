<?php

use App\Support\Barcode;

it('draws a code as bars, each character with three wide ones', function () {
    $bars = Barcode::bars('m-0001');

    // Eight characters with the start and stop: 9 bars and spaces each, 3 of them wide, and a gap between.
    expect(count($bars))->toBe(8 * 9 + 7)->and(array_sum($bars))->toBe(8 * (6 + 3 * 3) + 7)->and(array_slice($bars, 0, 9))->toBe([1, 3, 1, 1, 3, 1, 3, 1, 1]);
});

it('draws nothing for a letter a scanner could not read', fn () => expect(Barcode::bars('তেল'))->toBeNull()->and(Barcode::bars(''))->toBeNull());
