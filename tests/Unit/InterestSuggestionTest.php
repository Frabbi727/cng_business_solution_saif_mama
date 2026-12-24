<?php

use App\Enums\InterestMode;
use App\Support\InterestSuggestion;

it('suggests the interest', function (InterestMode $mode, string $rate, string $principal, int $months, string $interest) {
    expect(InterestSuggestion::for($mode, $rate, $principal, $months))->toBe($interest);
})->with([
    [InterestMode::PerYear, '10', '300000', 12, '30000.00'],
    [InterestMode::PerYear, '10', '300000', 18, '45000.00'],
    [InterestMode::PerYear, '12.5', '100001', 7, '7291.74'],
    [InterestMode::WholeContract, '10', '300000', 18, '30000.00'],
    [InterestMode::WholeContract, '0', '300000', 18, '0.00'],
    [InterestMode::Manual, '10', '300000', 12, '0.00'],
]);
