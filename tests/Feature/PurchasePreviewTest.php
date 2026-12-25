<?php

use App\Actions\Parts\CorrectPartsPurchase;
use App\Models\Part;
use App\Models\PurchaseItem;
use App\Models\User;
use App\Services\PurchasePreview;

beforeEach(function () {
    $this->actingAs(User::factory()->owner()->create());
    recordMoney('owner_in', '1000000', ['date' => '2026-12-01']);
    $this->mobil = Part::factory()->create(['sale_price' => '480']);
    $this->preview = app(PurchasePreview::class);
});

it('shows the same cost as is saved', function (string $qty, string $total, string $extra, string $average) {
    buyParts([partRow($this->mobil, '10', '4000')]);
    $after = $this->preview->after($this->mobil->refresh(), today()->toImmutable(), bcadd($qty, '0', 3), $total, $extra);
    buyParts([partRow($this->mobil, $qty, $total)], ['extra_cost' => $extra]);

    expect($after['average'])->toBe($average)
        ->and([$after['qty'], $after['value']])->toBe(stockOf($this->mobil))
        ->and($this->mobil->averageCost())->toBe($average);
})->with([
    'dearer' => ['20', '8600.00', '0.00', '420.00'],
    'cheaper' => ['20', '7400.00', '0.00', '380.00'],
    'with transport' => ['20', '8600.00', '300.00', '430.00'],
    'part of a litre' => ['1.5', '900.00', '12.00', '427.13'],
]);

it('starts from nothing', function () {
    expect($this->preview->after($this->mobil->refresh(), today()->toImmutable(), '20.000', '8600.00', '0.00')['average'])->toBe('430.00')
        ->and($this->preview->earlier($this->mobil))->toBeEmpty();
});

it('shows nothing while a value is missing', function (?string $qty, ?string $total, ?string $extra) {
    expect($this->preview->after($this->mobil->refresh(), today()->toImmutable(), $qty, $total, $extra))->toBeNull();
})->with([[null, '1.00', '0.00'], ['1.000', null, '0.00'], ['1.000', '1.00', null]]);

it('does not guess for a past date with later entries', function () {
    buyParts([partRow($this->mobil, '10', '4000')], ['date' => today()->toDateString()]);
    $after = fn (int $daysAgo): ?array => $this->preview->after($this->mobil->refresh(), today()->subDays($daysAgo)->toImmutable(), '20.000', '8600.00', '0.00');

    expect($after(1))->toBeNull()->and($after(0))->not->toBeNull();
});

it('lists the last five standing purchases, newest first', function () {
    $purchases = collect(range(1, 7))->map(fn (int $day) => buyParts([partRow($this->mobil, '1', (string) ($day * 100))], ['date' => "2026-12-0{$day}"]));
    correctDocument(CorrectPartsPurchase::class, $purchases->last(), null);

    expect($this->preview->earlier($this->mobil)->pluck('line_total')->all())->toBe(['600.00', '500.00', '400.00', '300.00', '200.00']);
});

it('warns about the selling and the buying price', function (string $sale, ?string $average, string $total, string $extra, ?string $lastTotal, array $keys) {
    $last = $lastTotal === null ? null : new PurchaseItem(['qty' => '10', 'line_total' => $lastTotal, 'extra_share' => '0']);
    $words = ['warn_loss' => ['cost' => '৳420'], 'warn_restock' => ['cost' => $extra === '0.00' ? '৳490' : '৳500'], 'warn_unusual' => ['last' => '৳400']];

    expect($this->preview->warnings($sale, $average, '20.000', $total, $extra, $last))
        ->toBe(array_map(fn (string $key): string => __("parts.{$key}", $words[$key]), $keys));
})->with([
    'loss' => ['400.00', '420.00', '8600.00', '0.00', '4000', ['warn_loss']],
    'buying again costs more' => ['480.00', '460.00', '9800.00', '0.00', null, ['warn_restock']],
    'also with transport' => ['495.00', '466.67', '9800.00', '200.00', null, ['warn_restock']],
    '20% dearer' => ['600.00', '453.33', '9600.00', '0.00', '4000', ['warn_unusual']],
    '20% cheaper' => ['600.00', '346.67', '6400.00', '0.00', '4000', ['warn_unusual']],
    'just under 20%' => ['600.00', '452.67', '9580.00', '0.00', '4000', []],
    'average not known' => ['480.00', null, '8600.00', '0.00', null, []],
]);
