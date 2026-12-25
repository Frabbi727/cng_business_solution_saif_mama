<?php

use App\Livewire\Cng\StockPage;
use App\Models\CngUnit;
use App\Models\Part;
use App\Models\User;
use Livewire\Livewire;

beforeEach(function () {
    $this->actingAs(User::factory()->owner()->create());
    [$this->first, $this->second] = [buyCng([cngRow(['chassis_no' => 'AAA1', 'engine_no' => 'EEE1'])])->units->sole(), buyCng([cngRow(['chassis_no' => 'BBB2', 'engine_no' => 'FFF2'])])->units->sole()];
});

it('gives each CNG its own code, shown on its page and in the list', function () {
    $code = sprintf('C-%04d', $this->first->id);

    expect($this->first->code())->toBe($code)->not->toBe($this->second->code());
    $this->get(route('cng.stock'))->assertSee($code)->assertSee($this->second->code());
    $this->get(route('cng.stock.show', $this->first))->assertSee('<svg role="img" aria-label="'.$code.'"', false);
});

it('finds a CNG by its scanned code', function (string $scanned) {
    $typed = str_replace('ID', sprintf('%04d', $this->second->id), $scanned);

    expect(CngUnit::query()->search($typed)->pluck('id')->all())->toBe([$this->second->id]);
    Livewire::test(StockPage::class)->set('search', $typed)->assertSee('BBB2')->assertDontSee('AAA1');
})->with(['C-ID', ' c-ID ']);

it('still finds a CNG by its chassis number', fn () => expect(CngUnit::query()->search('aaa')->pluck('id')->all())->toBe([$this->first->id]));

it('prints stickers with the name and the barcode, without a price', function () {
    $part = Part::factory()->create(['name' => 'Gear Oil', 'code' => 'M-0777', 'sale_price' => '654']);
    $labels = fn (string $address): int => substr_count($this->get($address)->assertOk()->getContent(), '<svg role="img"');

    $this->get(route('parts.stock.show', $part))->assertSee(route('print.part-labels', $part));
    $this->get(route('cng.stock.show', $this->first))->assertSee(route('print.cng-labels', $this->first));
    $this->get(route('print.part-labels', $part))->assertSee('Gear Oil')->assertSee('M-0777')->assertDontSee('654');
    $this->get(route('print.cng-labels', $this->first))->assertSee($this->first->code())->assertSee('AAA1');
    expect($labels(route('print.part-labels', $part)))->toBe(1)->and($labels(route('print.part-labels', [$part, 'copies' => '২৪'])))->toBe(24);
});

it('prints a sensible number of stickers whatever is typed', function (mixed $typed, int $copies) {
    $page = $this->get(route('print.cng-labels', [$this->first, 'copies' => $typed]))->assertOk();

    expect(substr_count($page->getContent(), '<svg role="img"'))->toBe($copies);
})->with([['0', 1], ['-3', 1], ['abc', 1], [['5'], 1], ['99999', 240]]);

it('prints no sticker for somebody who is not logged in', function () {
    auth()->logout();
    $this->get(route('print.cng-labels', $this->first))->assertRedirect(route('login'));
});
