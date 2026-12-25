<?php

use App\Actions\Parts\CorrectPartsPurchase;
use App\Actions\Parts\SavePart;
use App\Livewire\Parts\BuyPage;
use App\Livewire\Parts\PartPage;
use App\Livewire\Parts\ReturnPage;
use App\Livewire\Parts\SellPage;
use App\Models\HeldCart;
use App\Models\Part;
use App\Models\PartCategory;
use App\Models\Supplier;
use App\Models\User;
use Carbon\CarbonImmutable;
use Livewire\Livewire;

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-20 11:00', 'Asia/Dhaka'));
    $this->owner = User::factory()->owner()->create(['name' => 'Rabbi Owner']);
    $this->actingAs($this->owner);
    recordMoney('owner_in', '1000000', ['date' => '2026-12-01']);
    $this->supplier = Supplier::factory()->create(['name' => 'Dhaka Lubricants']);
    $this->oil = Part::factory()->create(['name' => 'Brake Oil', 'sale_price' => '390', 'min_stock' => '5']);
    buyParts([partRow($this->oil, '20', '6000')], ['supplier_id' => $this->supplier->id]);
});

function changePrice(Part $part, string $price): void
{
    test()->travel(1)->hours();
    app(SavePart::class)->changePrice($part->id, $price);
    test()->travel(1)->hours();
}

it('lists what has to be bought first, the shortest first', function () {
    $low = Part::factory()->create(['name' => 'Low Oil', 'min_stock' => '5']);
    buyParts([partRow($low, '3', '900')], ['supplier_id' => $this->supplier->id]);
    $none = Part::factory()->create(['name' => 'Gone Oil', 'min_stock' => '5']);
    Part::factory()->create(['name' => 'Off Oil', 'is_active' => false]);

    Livewire::test(BuyPage::class)->assertSeeInOrder(['Gone Oil', 'Low Oil'])->assertDontSee('Brake Oil')->assertDontSee('Off Oil')
        ->assertSee('৳300')->assertSee('02/12/2026')
        ->set('show', 'none')->assertSee('Gone Oil')->assertDontSee('Low Oil')
        ->set('show', 'all')->assertSeeInOrder(['Gone Oil', 'Low Oil', 'Brake Oil'])->assertDontSee('Off Oil')
        ->call('addPart', $none->id)->assertSee(__('parts.this_purchase'))->assertDontSee('Low Oil');
});

it('opens on all products when nothing is low, and searches all of them', function () {
    Livewire::test(BuyPage::class)->assertSee('Brake Oil');
    Part::factory()->create(['name' => 'Gone Oil', 'min_stock' => '5']);

    Livewire::test(BuyPage::class)->assertDontSee('Brake Oil')->set('partSearch', 'Brake')->assertSee('Brake Oil')->assertDontSee('Gone Oil')
        ->set('partSearch', 'zzz')->assertSee(__('settings.nothing_found'));
});

it('filters the products to buy by category', function () {
    $category = PartCategory::query()->create(['name' => 'Gear']);
    Part::factory()->create(['name' => 'Gear Oil', 'category_id' => $category->id, 'min_stock' => '5']);

    Livewire::test(BuyPage::class)->set('show', 'all')->set('categoryId', (string) $category->id)->assertSee('Gear Oil')->assertDontSee('Brake Oil')
        ->set('categoryId', 'x')->assertSee('Brake Oil');
});

it('shows a deleted purchase nowhere', function () {
    $purchase = buyParts([partRow($this->oil, '1', '777')], ['supplier_id' => $this->supplier->id, 'date' => '2026-12-05']);
    Livewire::test(BuyPage::class)->assertSee('৳777');
    correctDocument(CorrectPartsPurchase::class, $purchase, null);

    Livewire::test(BuyPage::class)->assertDontSee('৳777')->assertSee('৳300');
    Livewire::test(PartPage::class, ['part' => $this->oil->fresh()])->assertDontSee('৳777');
});

it('keeps the history of prices, purchases and sales on the page of the product', function () {
    sellParts([saleRow($this->oil, '2', '390')], ['paid_now' => '780']);
    changePrice($this->oil, '1200');
    changePrice($this->oil, '1500');
    sellParts([saleRow($this->oil, '1', '1500')], ['paid_now' => '1500']);

    Livewire::test(PartPage::class, ['part' => $this->oil->fresh()])
        ->assertSeeInOrder(['৳1,200', '৳1,500', '+৳300', 'Rabbi Owner', '৳390', '৳1,200', '+৳810'])
        ->assertSee('Dhaka Lubricants')->assertSee(__('parts.each', ['amount' => '৳300']))
        // The first sale keeps its price of 390 and its profit of 90 each.
        ->assertSeeInOrder(['৳1,500', '৳1,200', '৳390', '৳180']);
});

it('shows a salesman the prices and sales, without cost, supplier or profit', function () {
    sellParts([saleRow($this->oil, '2', '390')], ['paid_now' => '780']);
    changePrice($this->oil, '1200');
    $this->actingAs(User::factory()->create());

    Livewire::test(PartPage::class, ['part' => $this->oil->fresh()])->assertSee('৳1,200')->assertSee('৳390')
        ->assertDontSee('Dhaka Lubricants')->assertDontSee('৳300')->assertDontSee('৳180')->assertDontSee(__('parts.profit'));
});

it('says when a selling price changed while a cart was held, and takes the new one with one tap', function () {
    Livewire::test(SellPage::class)->call('addPart', $this->oil->id)->call('hold')->assertHasNoErrors();
    changePrice($this->oil, '1871');
    $this->actingAs(User::factory()->create());

    Livewire::test(SellPage::class)->call('resume', HeldCart::sole()->id)->assertSet('form.items.0.unit_price', '390')
        ->assertSee(__('parts.price_changed', ['name' => $this->oil->fullName(), 'old' => '৳390', 'new' => '৳1,871']))
        ->call('takeNewPrices')->assertSet('form.items.0.unit_price', '1871')->assertDontSee(__('parts.take_new_prices'));
});

it('does not mistake a bargained price for a changed one', function () {
    Livewire::test(SellPage::class)->call('addPart', $this->oil->id)->set('form.items.0.unit_price', '350')->call('hold');

    Livewire::test(SellPage::class)->call('resume', HeldCart::sole()->id)->assertSet('form.items.0.unit_price', '350')->assertDontSee(__('parts.take_new_prices'));
});

it('says nothing about a product that was taken out of the cart, or a price that came back', function () {
    Livewire::test(SellPage::class)->call('addPart', $this->oil->id)->call('hold');
    changePrice($this->oil, '1871');
    $page = Livewire::test(SellPage::class)->call('resume', HeldCart::sole()->id)->assertSee(__('parts.take_new_prices'));
    $page->call('removeItem', 0)->assertDontSee(__('parts.take_new_prices'));
    changePrice($this->oil, '390');

    Livewire::test(SellPage::class)->call('resume', HeldCart::sole()->id)->assertDontSee(__('parts.take_new_prices'));
});

it('shows earlier selling prices for a return without a bill', function () {
    changePrice($this->oil, '1871');

    Livewire::test(ReturnPage::class)->call('withoutSale')->call('addPart', $this->oil->id)
        ->assertSee(__('parts.earlier_prices', ['prices' => __('parts.price_until', ['amount' => '৳390', 'date' => '20/12/2026'])]));
});
