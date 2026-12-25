<?php

use App\Livewire\Parts\BuyPage;
use App\Models\ActivityLog;
use App\Models\Part;
use App\Models\Purchase;
use App\Models\Supplier;
use App\Models\User;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;

beforeEach(function () {
    $this->actingAs(User::factory()->owner()->create());
    recordMoney('owner_in', '1000000', ['date' => '2026-12-01']);
    $this->mobil = Part::factory()->create(['sale_price' => '480']);
    $this->supplier = Supplier::factory()->create();
    buyParts([partRow($this->mobil, '10', '4000')], ['supplier_id' => $this->supplier->id]);
});

/** @param array<string, mixed> $change */
function buyingPage(Part $part, Supplier $supplier, string $qty = '20', string $total = '8600', array $change = []): Testable
{
    $page = Livewire::test(BuyPage::class)->call('addPart', $part->id)
        ->set('form.supplier_id', (string) $supplier->id)->set('form.items.0.qty', $qty)->set('form.items.0.total', $total);

    foreach ($change as $field => $value) {
        $page->set("form.{$field}", $value);
    }

    return $page;
}

it('shows what is in stock before buying', function () {
    Livewire::test(BuyPage::class)->assertDontSee(__('parts.stock_now'))
        ->call('addPart', $this->mobil->id)
        ->assertSee([__('parts.stock_now'), '৳400', '৳4,000', '৳480', '৳80', $this->supplier->name]);
});

it('shows cost and profit after the purchase', function () {
    buyingPage($this->mobil, $this->supplier)->assertSee('৳420')->assertSee('৳60')
        ->assertSee(__('parts.dearer', ['amount' => '৳30', 'percent' => '7.5']));
    buyingPage($this->mobil, $this->supplier, '20', '7400')->assertSee('৳380')
        ->assertSee(__('parts.cheaper', ['amount' => '৳30', 'percent' => '7.5']));
    buyingPage($this->mobil, $this->supplier, change: ['extra_cost' => '600'])->assertSee('৳440');
});

it('saves the chosen price with the purchase', function (array $price, string $saved) {
    buyingPage($this->mobil, $this->supplier, change: $price)->call('save')->assertHasNoErrors()->confirmNow()
        ->assertHasNoErrors()->assertRedirect(route('parts.stock.show', $this->mobil));

    expect(stockOf($this->mobil))->toBe(['30.000', '12600.00'])->and($this->mobil->sale_price)->toBe($saved);
})->with([
    'keep' => [[], '480.00'],
    'taka' => [['price.mode' => 'profit', 'price.profit' => '80'], '500.00'],
    'percent' => [['price.mode' => 'percent', 'price.percent' => '20'], '504.00'],
    'typed' => [['price.mode' => 'typed', 'price.typed' => '499.50'], '499.50'],
    'unknown choice' => [['price.mode' => 'free'], '480.00'],
    'no choice at all' => [['price' => 'x'], '480.00'],
]);

it('reads Bangla digits', function () {
    buyingPage($this->mobil, $this->supplier, '২০', '৮,৬০০', ['price.mode' => 'profit', 'price.profit' => '৮০'])->assertSee('৳500')->call('save')->confirmNow();

    expect($this->mobil->refresh()->sale_price)->toBe('500.00');
});

it('does not crash on half-typed values', function (mixed $value) {
    buyingPage($this->mobil, $this->supplier)->set('form.items.0.qty', $value)->assertOk()->assertDontSee('৳420');
    buyingPage($this->mobil, $this->supplier)->set('form.items.0.total', $value)->assertOk()->assertDontSee('৳420');
    buyingPage($this->mobil, $this->supplier)->set('form.extra_cost', in_array($value, ['', []], true) ? 'x' : $value)->assertOk()->assertDontSee('৳420');
    buyingPage($this->mobil, $this->supplier, change: ['price.mode' => 'profit', 'price.profit' => $value])->assertOk()->assertSee('৳420')
        ->call('save')->assertHasErrors('form.price.profit')->assertSet('confirmReview', null);
})->with(['', '1.', 'abc', [[]]]);

it('shows the whole purchase in the review', function () {
    $page = buyingPage($this->mobil, $this->supplier, change: ['price.mode' => 'profit', 'price.profit' => '80', 'paid_now' => '1000', 'extra_cost' => '0'])->call('save');
    $review = json_encode($page->get('confirmReview'), JSON_UNESCAPED_UNICODE);

    foreach ([$this->mobil->name, $this->supplier->name, '৳8,600', '৳7,600', '৳400', '৳420', '৳480', '৳500'] as $text) {
        expect($review)->toContain($text);
    }
});

it('warns and still saves', function () {
    $page = buyingPage($this->mobil, $this->supplier, '20', '9800')->assertSee(__('parts.warn_restock', ['cost' => '৳490']))->call('save');

    expect($page->get('confirmReview')['warnings'])->toContain(__('parts.warn_restock', ['cost' => '৳490']));
    $page->confirmNow()->assertHasNoErrors();
    expect(Purchase::count())->toBe(2);
});

it('is ready for the next purchase when the owner goes back after saving', function () {
    $page = buyingPage($this->mobil, $this->supplier, change: ['price.mode' => 'profit', 'price.profit' => '80']);
    $usedId = $page->get('requestId');
    $page->call('save')->confirmNow()->assertRedirect(route('parts.stock.show', $this->mobil))
        ->assertSet('form.items', [])->assertSet('form.supplier_id', '')->assertSet('form.price.mode', 'keep');

    expect($page->get('requestId'))->not->toBe($usedId);
});

it('names a loss beside the profit it was before', function () {
    buyingPage($this->mobil, $this->supplier, change: ['price.mode' => 'typed', 'price.typed' => '400'])
        ->assertSee(__('parts.profit_each'))->assertSee(__('parts.loss').' ৳20')->assertSee(__('parts.warn_loss', ['cost' => '৳420']))
        // Without its key an option can take over the radio button of another one that disappears.
        ->assertSeeHtml('wire:key="price-typed"');
});

it('saves the reviewed price when a bill comes in between', function () {
    $page = buyingPage($this->mobil, $this->supplier, change: ['price.mode' => 'profit', 'price.profit' => '80'])->call('save');
    sellParts([saleRow($this->mobil, '1', '480')], ['paid_now' => '480']);
    $page->confirmNow()->assertHasNoErrors();

    expect(stockOf($this->mobil)[0])->toBe('29.000')->and($this->mobil->sale_price)->toBe('500.00');
});

it('does not write over a price that was changed meanwhile', function () {
    $page = buyingPage($this->mobil, $this->supplier)->call('save');
    $this->mobil->update(['sale_price' => '490']);
    $page->confirmNow();

    expect($this->mobil->refresh()->sale_price)->toBe('490.00');
});

it('offers only keep and typed for a past date with later entries', function () {
    buyParts([partRow($this->mobil, '1', '400')], ['date' => today()->toDateString()]);
    $page = buyingPage($this->mobil, $this->supplier, change: ['price.mode' => 'percent', 'price.percent' => '20'])
        ->set('form.date', today()->subDay()->toDateString())->assertSet('form.price.mode', 'keep')
        ->assertSee(__('parts.after_unknown'))->assertDontSee(__('parts.price_percent'))->assertDontSee(__('parts.price_profit'))->assertSee(__('parts.price_typed'));

    $page->set('form.price.mode', 'percent')->call('save')->assertHasErrors('form.price.percent')
        ->set('form.price.mode', 'typed')->set('form.price.typed', '510')->call('save')->assertHasNoErrors()->confirmNow()->assertHasNoErrors();
    expect($this->mobil->refresh()->sale_price)->toBe('510.00');
});

it('has one product at a time', function () {
    $other = Part::factory()->create();
    $page = buyingPage($this->mobil, $this->supplier, change: ['price.mode' => 'typed', 'price.typed' => '500'])->call('addPart', $other->id)
        ->assertCount('form.items', 1)->assertSet('form.items.0', ['part_id' => (string) $other->id, 'qty' => '', 'total' => ''])
        ->assertSet('form.price', ['mode' => 'keep', 'profit' => '', 'percent' => '', 'typed' => '']);

    $page->set('form.items', [partRow($this->mobil, '1', '10'), partRow($other, '1', '10')])->call('save')->assertHasErrors('form.items');
});

it('says so when there is nothing to compare', function () {
    Livewire::test(BuyPage::class)->call('addPart', Part::factory()->create()->id)->assertSee(__('parts.no_stock'))->assertSee(__('parts.never_bought'));
});

it('keeps the price through the question about going below zero', function () {
    $page = buyingPage($this->mobil, $this->supplier, change: ['paid_now' => '2000000', 'price.mode' => 'profit', 'price.profit' => '80'])->call('save')->confirmNow();
    expect($page->get('confirmMessage'))->not->toBeNull()->and($this->mobil->refresh()->sale_price)->toBe('480.00');
    $page->confirmNow()->assertHasNoErrors();

    expect($this->mobil->refresh()->sale_price)->toBe('500.00')->and(ActivityLog::query()->whereMorphedTo('subject', $this->mobil)->count())->toBe(1);
});

it('is for the owner only', function () {
    $this->actingAs(User::factory()->create());
    $this->get(route('parts.buy'))->assertForbidden();
});
