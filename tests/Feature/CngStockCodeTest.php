<?php

use App\Livewire\Cng\StockPage;
use App\Models\CngUnit;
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
