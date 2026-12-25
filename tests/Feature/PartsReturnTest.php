<?php

use App\Actions\Parts\BuyParts;
use App\Actions\Parts\ReturnParts;
use App\Enums\AccountCode;
use App\Exceptions\BelowZeroException;
use App\Livewire\Parts\ReturnPage;
use App\Livewire\Parts\ReturnsPage;
use App\Livewire\Parts\SalePage;
use App\Models\Customer;
use App\Models\MoneyAccount;
use App\Models\Part;
use App\Models\PartReturn;
use App\Models\PartReturnItem;
use App\Models\User;
use App\Services\AccountsChecker;
use App\Services\PartSaleCalculator;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-20 11:00', 'Asia/Dhaka'));
    $this->owner = User::factory()->owner()->create();
    $this->salesman = User::factory()->create();
    $this->actingAs($this->owner);
    $this->cash = MoneyAccount::query()->orderBy('id')->firstOrFail();
    recordMoney('owner_in', '1000000', ['date' => '2026-12-01']);
    $this->mobil = Part::factory()->create(['name' => 'Mobil 4T']);
    $this->purchase = buyParts([partRow($this->mobil, '100', '50000')], ['paid_now' => '50000']);
    $this->customer = Customer::factory()->create();
    $this->sale = sellParts([saleRow($this->mobil, '10', '650', ['discount_type' => 'percent', 'discount_value' => '10'])], [
        'discount_type' => 'flat', 'discount_value' => '50', 'customer_id' => (string) $this->customer->id, 'paid_now' => '5000',
    ]);
    $this->sums = fn (): array => app(PartSaleCalculator::class)->sums([$this->sale->id])[$this->sale->id];
});

afterEach(fn () => expect(app(AccountsChecker::class)->run())->toBe([]));

it('suggests the price after both discounts, lowers the baki first and refunds the rest', function () {
    $page = Livewire::test(ReturnPage::class, ['sale' => (string) $this->sale->id])->set('form.items.0.qty', '4')
        ->assertSet('form.items.0.value', '2320.00')->assertSee('৳1,520')->call('save')->assertHasNoErrors();
    expect($page->get('confirmMessage'))->toContain('৳2,320')->toContain('৳1,520');
    $page->confirmNow()->assertHasNoErrors();

    $return = PartReturn::sole();
    expect($return->value)->toBe('2320.00')->and($return->refund)->toBe('1520.00')->and($return->items->sole())->cost->toBe('2000.00')->discount->toBe('280.00')
        ->and(($this->sums)())->toMatchArray(['due' => '0.00', 'returned' => '2320.00', 'refunded' => '1520.00'])
        ->and($this->mobil->fresh())->qty_on_hand->toBe('94.000')->stock_value->toBe('47000.00')
        ->and($this->cash->balance())->toBe('953480.00')
        ->and(balanceOf(AccountCode::PartsSales))->toBe('3900.00')->and(balanceOf(AccountCode::DiscountGiven))->toBe('-420.00')->and(balanceOf(AccountCode::PartsCost))->toBe('3000.00');
});

it('only lowers the baki when the value is not more', function () {
    $return = returnParts($this->sale, [returnRow($this->mobil, '1', '580')]);
    expect($return->refund)->toBe('0.00')->and($return->paymentLines)->toHaveCount(0)->and(($this->sums)()['due'])->toBe('220.00');
});

it('gives back exactly the cost and discount of the sale over several returns', function () {
    app(BuyParts::class)->handle((string) Str::uuid(), partsPurchaseForm([partRow($this->mobil, '3', '100')], ['supplier_id' => $this->purchase->supplier_id]));
    $sale = sellParts([saleRow($this->mobil, '3', '600', ['discount_type' => 'flat', 'discount_value' => '100'])], ['paid_now' => '1700']);
    foreach (['566.67', '566.66', '566.67'] as $value) {
        returnParts($sale, [returnRow($this->mobil, '1', $value)]);
    }
    $items = PartReturnItem::query()->whereHas('return', fn ($return) => $return->where('part_sale_id', $sale->id));
    expect((clone $items)->sum('cost'))->toEqual($sale->items()->sole()->cost_total)->and((clone $items)->sum('discount'))->toEqual('100.00')->and((clone $items)->sum('value'))->toEqual('1700.00');
});

it('refuses more than was sold, earlier returns included', function (string $qty) {
    returnParts($this->sale, [returnRow($this->mobil, '7', '100')]);
    expect(fn () => returnParts($this->sale, [returnRow($this->mobil, $qty, '100')]))->toThrow(ValidationException::class)->and(PartReturn::count())->toBe(1);
})->with(['3.001', '4', '0', 'x']);

it('refuses a value above the baki and the money not yet given back', function () {
    waiveParts($this->sale, '300');
    expect(fn () => returnParts($this->sale, [returnRow($this->mobil, '1', '5500.01')]))->toThrow(ValidationException::class);
    returnParts($this->sale, [returnRow($this->mobil, '1', '5500')]);
    expect(($this->sums)())->toMatchArray(['due' => '0.00', 'refunded' => '5000.00'])
        ->and(fn () => returnParts($this->sale, [returnRow($this->mobil, '1', '0.01')]))->toThrow(ValidationException::class);
});

it('refuses a day before the sale, a product not on the bill and an empty return', function () {
    $other = Part::factory()->create();
    expect(fn () => returnParts($this->sale, [returnRow($this->mobil, '1', '1')], ['date' => '2026-12-19']))->toThrow(ValidationException::class)
        ->and(fn () => returnParts($this->sale, [returnRow($other, '1', '1')]))->toThrow(ValidationException::class)
        ->and(fn () => returnParts($this->sale, [returnRow($this->mobil, '', '')]))->toThrow(ValidationException::class);
});

it('leaves the cost of damaged goods as a loss', function () {
    returnParts($this->sale, [returnRow($this->mobil, '4', '2320', false)]);
    expect($this->mobil->fresh())->qty_on_hand->toBe('90.000')->stock_value->toBe('45000.00')->and(balanceOf(AccountCode::PartsCost))->toBe('5000.00');
});

it('takes back goods sold before the app at the average cost, all of it refunded', function () {
    $page = Livewire::test(ReturnPage::class)->call('withoutSale')->call('addPart', $this->mobil->id)->set('form.items.0.qty', '2')->assertSet('form.items.0.value', '1300.00')
        ->call('save')->confirmNow()->assertHasNoErrors();
    $return = PartReturn::sole();
    expect($return)->part_sale_id->toBeNull()->refund->toBe('1300.00')->and($return->items->sole()->cost)->toBe('1000.00')
        ->and($this->mobil->fresh())->qty_on_hand->toBe('92.000')->stock_value->toBe('46000.00');
    $page->assertRedirect(route('parts.returns'));
    Livewire::test(ReturnsPage::class)->assertSee('৳1,300');
});

it('uses the last average cost when nothing is left in stock', function () {
    sellParts([saleRow($this->mobil, '90', '650')], ['paid_now' => '58500']);
    returnParts(null, [returnRow($this->mobil, '1', '600')]);
    expect($this->mobil->fresh())->qty_on_hand->toBe('1.000')->stock_value->toBe('500.00');
});

it('refunds a walk-in buyer', function () {
    $sale = sellParts([saleRow($this->mobil, '2', '650')], ['paid_now' => '1300']);
    expect(returnParts($sale, [returnRow($this->mobil, '2', '1300')])->refund)->toBe('1300.00');
});

it('asks before an account goes below zero', function () {
    recordMoney('owner_out', '955000');
    expect(fn () => returnParts($this->sale, [returnRow($this->mobil, '4', '2320')], [], false))->toThrow(BelowZeroException::class)->and(PartReturn::count())->toBe(0);
});

it('works out later costs again after a back-dated return', function () {
    $this->travel(2)->days();
    app(BuyParts::class)->handle((string) Str::uuid(), partsPurchaseForm([partRow($this->mobil, '90', '90000')], ['date' => '2026-12-21', 'supplier_id' => $this->purchase->supplier_id]));
    $later = sellParts([saleRow($this->mobil, '10', '900')], ['paid_now' => '9000']);
    expect($later->items->sole()->cost_total)->toBe('7500.00');
    returnParts($this->sale, [returnRow($this->mobil, '10', '5800')], ['date' => '2026-12-20']);
    expect($later->items()->sole()->cost_total)->toBe('7368.42');
});

it('finds the bill on the page and shows the return on it', function () {
    Livewire::test(ReturnPage::class)->set('saleSearch', 'b-00001')->assertSee('B-00001')->call('chooseSale', $this->sale->id)->assertSee('Mobil 4T');
    returnParts($this->sale, [returnRow($this->mobil, '4', '2320')]);
    Livewire::test(SalePage::class, ['partSale' => $this->sale])->assertSee(__('enums.item_type.part_return'))->assertSee('৳2,320')->assertSee('৳480');
});

it('is only for the owner, and shows a salesman no cost', function () {
    returnParts($this->sale, [returnRow($this->mobil, '3', '1740')], ['note' => 'গোপন কারণ']);
    $this->actingAs($this->salesman);
    $this->get(route('parts.returns'))->assertForbidden();
    expect(fn () => returnParts($this->sale, [returnRow($this->mobil, '1', '1')]))->toThrow(AuthorizationException::class);
    expect($this->get(route('parts.sales.show', $this->sale))->assertOk()->getContent())->not->toContain('1,500')->not->toContain('1500')->not->toContain('গোপন কারণ');
});

it('saves a double tap once', function () {
    $id = (string) Str::uuid();
    $form = partReturnForm($this->sale, [returnRow($this->mobil, '1', '580')]);
    app(ReturnParts::class)->handle($id, $form);
    app(ReturnParts::class)->handle($id, $form);
    expect(PartReturn::count())->toBe(1);
});
