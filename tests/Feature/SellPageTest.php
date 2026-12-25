<?php

use App\Actions\Money\SaveMoneyAccount;
use App\Actions\Parts\CorrectPartSale;
use App\Actions\Parts\SellParts;
use App\Enums\PaymentPurpose;
use App\Enums\ProductKind;
use App\Livewire\Parts\EditPartSalePage;
use App\Livewire\Parts\SalePage;
use App\Livewire\Parts\SalesPage;
use App\Livewire\Parts\SellPage;
use App\Models\Brand;
use App\Models\Customer;
use App\Models\MoneyAccount;
use App\Models\Part;
use App\Models\PartCategory;
use App\Models\PartSale;
use App\Models\ShopSetting;
use App\Models\User;
use App\Services\AccountsChecker;
use App\Services\LedgerService;
use App\Services\ProductTiles;
use App\Support\Money;
use Carbon\CarbonImmutable;
use Illuminate\Validation\ValidationException;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-20 11:00', 'Asia/Dhaka'));
    $this->owner = User::factory()->owner()->create();
    $this->salesman = User::factory()->create();
    $this->actingAs($this->owner);
    $this->cash = MoneyAccount::query()->orderBy('id')->firstOrFail();
    $this->oil = PartCategory::query()->create(['name' => 'Engine oil', 'is_active' => true]);
    $this->gear = PartCategory::query()->create(['name' => 'Gear oil', 'is_active' => true]);
    $this->shell = Part::factory()->create(['name' => 'Shell', 'grade' => '20W-50', 'size' => '1 L', 'category_id' => $this->oil->id, 'sale_price' => '650', 'code' => '8901']);
    $this->castrol = Part::factory()->create(['name' => 'Castrol', 'category_id' => $this->gear->id, 'sale_price' => '400']);
    buyParts([partRow($this->shell, '100', '48700'), partRow($this->castrol, '50', '15300')]);
});

afterEach(fn () => expect(app(AccountsChecker::class)->run())->toBe([]));

/** @return list<string> */
function tileNames(ProductKind $kind = ProductKind::Mobil, ?int $categoryId = null, string $search = '', int $limit = 60): array
{
    return app(ProductTiles::class)->for($kind, $categoryId, $search, $limit)->pluck('name')->all();
}

it('shows Mobil first, and the spare parts tab only when they are sold', function () {
    $brakes = PartCategory::query()->create(['name' => 'Brakes', 'kind' => 'spare', 'is_active' => true]);
    Part::factory()->create(['name' => 'Brake shoe', 'category_id' => $brakes->id]);

    Livewire::test(SellPage::class)->assertSee(['Shell', '20W-50', '৳650', 'Castrol'])->assertDontSee('Brake shoe')->assertDontSeeHtml("\$set('kind', 'spare')")
        ->set('kind', 'spare')->assertSee('Shell')->assertDontSee('Brake shoe');

    ShopSetting::current()->update(['sells_spare_parts' => true]);
    Livewire::test(SellPage::class)->assertSee('Shell')->assertDontSee('Brake shoe')->assertSeeHtml("\$set('kind', 'spare')")
        ->set('kind', 'spare')->assertSee('Brake shoe')->assertDontSee('Castrol');
});

it('narrows the tiles by category and by search', function () {
    $front = PartCategory::query()->create(['name' => 'Heavy gear oil', 'parent_id' => $this->gear->id, 'is_active' => true]);
    Part::factory()->create(['name' => 'Gulf', 'category_id' => $front->id]);

    expect(tileNames())->toBe(['Castrol', 'Gulf', 'Shell'])
        ->and(tileNames(categoryId: $this->gear->id))->toBe(['Castrol', 'Gulf'])
        ->and(tileNames(categoryId: $front->id))->toBe(['Gulf'])
        ->and(tileNames(search: 'shell 1'))->toBe(['Shell'])
        ->and(tileNames(limit: 2))->toBe(['Castrol', 'Gulf']);
    Livewire::test(SellPage::class)->set('tab', (string) $this->gear->id)->assertSee('Gulf')->assertDontSee('20W-50')
        ->set('partSearch', 'shell')->assertSee('20W-50')->assertDontSee('Gulf');
});

it('puts the sizes of one product on one tile', function () {
    $big = Part::factory()->create(['name' => 'SHELL', 'grade' => '20w-50', 'size' => '4 L', 'category_id' => $this->oil->id, 'sale_price' => '2400']);
    $brand = Brand::query()->create(['name' => 'Other', 'used_for' => 'parts', 'is_active' => true]);
    Part::factory()->create(['name' => 'Shell', 'grade' => '20W-50', 'brand_id' => $brand->id, 'category_id' => $this->oil->id]);

    $tiles = app(ProductTiles::class)->for(ProductKind::Mobil, $this->oil->id, '');
    expect($tiles)->toHaveCount(2)->and($tiles->firstWhere('brand', null)['parts']->pluck('id')->all())->toBe([$this->shell->id, $big->id]);
    Livewire::test(SellPage::class)->assertSee(['1 L', '4 L', '৳2,400']);
});

it('opens on the products that are on the most bills, and leaves out old and deleted ones', function () {
    Livewire::test(SellPage::class)->assertViewHas('openTab', 'all');

    sellParts([saleRow($this->castrol, '1', '400')], ['paid_now' => '400']);
    sellParts([saleRow($this->castrol, '1', '400')], ['paid_now' => '400']);
    sellParts([saleRow($this->shell, '30', '650')], ['paid_now' => '19500']);
    expect(app(ProductTiles::class)->frequent(ProductKind::Mobil)->pluck('name')->all())->toBe(['Castrol', 'Shell']);
    Livewire::test(SellPage::class)->assertViewHas('openTab', 'frequent')->assertSeeInOrder(['Castrol', 'Shell']);

    correctDocument(CorrectPartSale::class, PartSale::query()->latest('id')->first(), null);
    expect(app(ProductTiles::class)->frequent(ProductKind::Mobil)->pluck('name')->all())->toBe(['Castrol']);
    $this->travel(91)->days();
    expect(app(ProductTiles::class)->frequent(ProductKind::Mobil)->all())->toBe([]);
});

it('adds one more when a product is tapped again', function () {
    Livewire::test(SellPage::class)->call('addPart', $this->shell->id)->call('addPart', $this->castrol->id)->call('addPart', $this->shell->id)
        ->assertCount('form.items', 2)->assertSet('form.items.0.qty', '2')
        ->set('form.items.0.qty', '1.5')->call('addPart', $this->shell->id)->assertSet('form.items.0.qty', '2.5')
        ->set('form.items.0.qty', 'x')->call('addPart', $this->shell->id)->assertSet('form.items.0.qty', '1');
});

it('adds a product by its code, with a quantity before a star', function (string $typed, string $qty) {
    Livewire::test(SellPage::class)->set('partSearch', $typed)->call('enterCode')
        ->assertCount('form.items', 1)->assertSet('form.items.0.part_id', (string) $this->shell->id)->assertSet('form.items.0.qty', $qty)->assertSet('partSearch', '');
})->with([
    'a code' => ['8901', '1'], 'five of it' => ['5*8901', '5'], 'Bangla digits' => ['৫*৮৯০১', '5'], 'part of a unit' => ['1.5*8901', '1.5'], 'the only match of a search' => ['2*shell', '2'],
]);

it('adds nothing for an unknown code or a search with many matches', function (string $typed, bool $hasError) {
    $page = Livewire::test(SellPage::class)->set('partSearch', $typed)->call('enterCode')->assertCount('form.items', 0)->assertSet('partSearch', $typed);
    $hasError ? $page->assertHasErrors('partSearch') : $page->assertHasNoErrors();
})->with([['7777', true], ['0*8901', true], ['s', false], ['', false]]);

it('never sends a cost to a salesman', function () {
    $this->actingAs($this->salesman);
    $page = Livewire::test(SellPage::class)->call('addPart', $this->shell->id)->set('form.items.0.unit_price', '500');

    // 487 and 306 are the costs of one, 48,700 and 15,300 of the stock.
    expect($page->html().json_encode($page->snapshot).json_encode($page->effects))->not->toMatch('/48,?700|15,?300|\b487\b|\b306\b|stock_value/');
});

/** A page with these products already tapped. */
function tillWith(Part ...$parts): Testable
{
    $page = Livewire::test(SellPage::class);

    foreach ($parts as $part) {
        $page->call('addPart', $part->id);
    }

    return $page;
}

it('saves only the total when more is received, and shows the change', function () {
    $before = $this->cash->balance();
    $page = tillWith($this->shell)->set('form.paid_now', '1000')->assertViewHas('change', '350.00')->assertViewHas('due', '0.00')->assertSee('৳350');
    $page->call('save')->assertHasNoErrors()->confirmNow()->assertHasNoErrors();

    expect(PartSale::sole())->total->toBe('650.00')->paid_now->toBe('650.00')->and($this->cash->balance())->toBe(Money::add($before, '650'));
});

it('works out the due and the change again when the cart changes', function () {
    tillWith($this->shell, $this->castrol)->set('form.paid_now', '1000')->assertViewHas('due', '50.00')->assertViewHas('change', '0.00')
        ->call('removeItem', 1)->assertViewHas('due', '0.00')->assertViewHas('change', '350.00')
        ->call('changeQty', 0, 1)->assertViewHas('due', '300.00')->assertViewHas('change', '0.00');
});

it('takes a part of the price from a named customer and leaves the rest due', function () {
    $customer = Customer::factory()->create();
    $page = tillWith($this->shell)->set('form.paid_now', '৫০০')->call('save')->assertHasErrors('form.customer_id');
    $page->call('chooseCustomer', $customer->id)->assertViewHas('due', '150.00')->call('save')->confirmNow()->assertHasNoErrors();

    expect(PartSale::sole())->paid_now->toBe('500.00')->customer_id->toBe($customer->id)
        ->and(app(LedgerService::class)->customerBalance($customer))->toBe('150.00');
    tillWith($this->shell)->call('chooseCustomer', $customer->id)->assertViewHas('customerDue', '150.00')->assertSee(__('parts.owes_now', ['amount' => '৳150']));
});

it('splits a payment over accounts, and refuses more than the total', function () {
    $bkash = app(SaveMoneyAccount::class)->handle(['type' => 'mobile', 'name' => 'bKash']);
    $page = tillWith($this->shell)->set('form.paid_now', '400')->call('splitPayment')
        ->assertSet('form.lines.0.amount', '400')->assertSet('form.lines.1.money_account_id', (string) $bkash->id)->assertViewHas('due', '250.00')
        ->set('form.lines.1.amount', '300')->call('save')->assertHasErrors('form.paid_now')
        ->call('fillRest', 1)->assertSet('form.lines.1.amount', '250.00')->assertViewHas('due', '0.00')
        ->set('form.lines.1.note', 'TrxID 9X1')->call('save')->assertHasNoErrors()->confirmNow()->assertHasNoErrors();

    $sale = PartSale::sole();
    expect($sale->paid_now)->toBe('650.00')->and($bkash->balance())->toBe('250.00')
        ->and($sale->paymentLines->pluck('note')->all())->toBe([null, 'TrxID 9X1'])
        ->and($sale->linesInWords(PaymentPurpose::Payment))->toContain('bKash ৳250 (TrxID 9X1)');
    $this->get(route('parts.sales.show', $sale))->assertSee('TrxID 9X1');
    $this->get(route('print.part-sales', $sale))->assertSee('TrxID 9X1');

    // A correction shows the note, and keeps it.
    $edit = Livewire::test(EditPartSalePage::class, ['partSale' => $sale])->assertSet('form.lines.1.note', 'TrxID 9X1');
    correctDocument(CorrectPartSale::class, $sale, [...$edit->get('form'), 'note' => 'x']);
    expect($sale->fresh()->paymentLines->pluck('note')->all())->toBe([null, 'TrxID 9X1']);
});

it('goes back to one account with what is left on it', function () {
    app(SaveMoneyAccount::class)->handle(['type' => 'mobile', 'name' => 'bKash']);
    tillWith($this->shell)->set('form.paid_now', '400')->call('splitPayment')->set('form.lines.1.amount', '100')
        ->call('removePayment', 0)->assertCount('form.lines', 1)->assertSet('form.paid_now', '100')->assertViewHas('due', '550.00');
});

it('refuses a payment note that is too long', function () {
    tillWith($this->shell)->call('payAll')->set('form.lines.0.note', str_repeat('x', 101))->call('save')->assertHasErrors('form.lines');
});

it('changes a quantity by one and never below one step', function () {
    tillWith($this->shell)->call('changeQty', 0, 1)->assertSet('form.items.0.qty', '2')->call('changeQty', 0, -1)->call('changeQty', 0, -1)->assertSet('form.items.0.qty', '1')
        ->set('form.items.0.qty', '2.5')->call('changeQty', 0, -1)->assertSet('form.items.0.qty', '1.5')->call('changeQty', 0, 500)->assertSet('form.items.0.qty', '2.5')->call('changeQty', 7, 1)->assertCount('form.items', 1);
});

it('warns in the cart when there is not enough in stock', function () {
    tillWith($this->shell)->set('form.items.0.qty', '101')->assertSee(__('parts.not_enough', ['left' => '100']));
});

it('empties the cart after asking', function () {
    tillWith($this->shell)->set('form.paid_now', '10')->call('askToEmpty')->assertCount('form.items', 1)->confirmNow()
        ->assertCount('form.items', 0)->assertSet('form.paid_now', '');
});

it('marks a price below cost for the owner only', function () {
    $page = tillWith($this->shell)->set('form.items.0.unit_price', '480')->assertViewHas('belowCost', [0 => '7.00'])->assertSee(__('parts.below_cost_by', ['amount' => '৳7']));
    $page->set('form.items.0.unit_price', '487')->assertViewHas('belowCost', []);

    $this->actingAs($this->salesman);
    $page = tillWith($this->shell)->set('form.items.0.unit_price', '480')->assertViewHas('belowCost', []);
    expect($page->html().json_encode($page->snapshot).json_encode($page->effects))->not->toContain('৳7<')->not->toContain('487');
});

it('still refuses more than the total in the books and in a correction', function () {
    $form = partSaleForm([saleRow($this->shell, '1', '650')], ['paid_now' => '651']);
    expect(fn () => app(SellParts::class)->check($form))->toThrow(ValidationException::class);

    $sale = sellParts([saleRow($this->shell, '1', '650')], ['paid_now' => '650']);
    Livewire::test(EditPartSalePage::class, ['partSale' => $sale])->set('form.paid_now', '651')->set('form.reason', 'x')->call('previewChange')->assertHasErrors('form.paid_now');
});

it('offers cash in and out to the owner only', function () {
    Livewire::test(SellPage::class)->assertSeeHtml(route('money.owner'))->assertSeeHtml(route('expenses.new'));
    $this->actingAs($this->salesman);
    Livewire::test(SellPage::class)->assertDontSeeHtml(route('money.owner'))->assertDontSeeHtml(route('expenses.new'));
});

it('uses plain English for money that is owed', function () {
    $this->owner->update(['locale' => 'en']);
    app()->setLocale('en');
    $customer = Customer::factory()->create();
    $sale = sellParts([saleRow($this->shell, '2', '650')], ['paid_now' => '300', 'customer_id' => (string) $customer->id]);
    $pages = [
        tillWith($this->shell)->call('chooseCustomer', $customer->id)->call('save')->html(),
        tillWith($this->shell)->call('save')->html(),
        Livewire::test(SalePage::class, ['partSale' => $sale])->call('startMaf')->html(),
        Livewire::test(SalesPage::class)->html(),
        $this->get(route('print.part-sales', $sale))->getContent(),
    ];

    foreach ($pages as $html) {
        expect(strip_tags((string) preg_replace('/wire:(snapshot|effects)="[^"]*"/', '', $html)))->toContain('Due')->not->toMatch('/\b(baki|dena|maf)\b/i');
    }
});

it('opens on every product while only a few have been sold', function () {
    Part::factory()->count(4)->create(['category_id' => $this->oil->id]);
    sellParts([saleRow($this->shell, '1', '650')], ['paid_now' => '650']);

    Livewire::test(SellPage::class)->assertViewHas('openTab', 'all')->assertViewHas('tabs', fn (array $tabs): bool => array_key_first($tabs) === 'frequent')
        ->set('tab', 'frequent')->assertViewHas('openTab', 'frequent')->assertDontSee('Castrol');
});

it('stays usable while a date, price or quantity is half typed', function (string $field, string $value) {
    tillWith($this->shell)->set($field, $value)->assertOk()->call('save')->assertHasErrors();
})->with([['form.date', ''], ['form.date', '2026-1'], ['form.items.0.unit_price', ''], ['form.items.0.qty', ''], ['form.items.0.part_id', '999999'], ['form.paid_now', '12.']]);

it('suggests the notes a customer is likely to hand over', function (string $price, array $amounts) {
    tillWith($this->shell)->set('form.items.0.unit_price', $price)->assertViewHas('quickCash', $amounts);
})->with([
    ['370', ['370.00', '400.00', '500.00', '1000.00']],
    ['650', ['650.00', '700.00', '1000.00']],
    ['1000', ['1000.00']],
    ['1230.50', ['1230.50', '1300.00', '1500.00', '2000.00']],
]);

it('suggests nothing for an empty cart', function () {
    Livewire::test(SellPage::class)->assertViewHas('quickCash', []);
});

it('fills in and adds up the cash that is handed over', function () {
    tillWith($this->shell)->call('receive', '1000')->assertSet('form.paid_now', '1000')->assertViewHas('change', '350.00')
        ->call('receiveMore', 50)->assertSet('form.paid_now', '1050.00')
        ->set('form.paid_now', 'abc')->call('receiveMore', 500)->assertSet('form.paid_now', '500.00')
        ->call('receiveMore', -400)->call('receiveMore', 7)->assertSet('form.paid_now', '500.00');
});

it('says at once that a due needs a customer', function () {
    $customer = Customer::factory()->create();
    tillWith($this->shell)->assertSee(__('parts.baki_needs_customer'))->call('payAll')->assertDontSee(__('parts.baki_needs_customer'));
    tillWith($this->shell)->call('chooseCustomer', $customer->id)->assertDontSee(__('parts.baki_needs_customer'));
});

it('shows the previous due while choosing a customer, under the bill, and added to what stays due', function () {
    $customer = Customer::factory()->create(['name' => 'Old Due']);
    tillWith($this->shell)->call('chooseCustomer', $customer->id)->set('form.paid_now', '500')->call('save')->confirmNow()->assertHasNoErrors();

    $order = fn (Testable $page, array $texts) => expect(strip_tags($page->html()))->toMatch('/'.implode('.*', array_map(fn (string $text): string => preg_quote($text, '/'), $texts)).'/su');

    $page = tillWith($this->shell)->set('customerSearch', 'Old Due');
    $order($page, ['Old Due', __('parts.owes_now', ['amount' => '৳150'])]);

    $page->call('chooseCustomer', $customer->id)->assertSeeHtml('href="'.route('money.receive', ['customer' => $customer->id]).'"');
    $order($page, [__('parts.total'), '৳650', __('parts.previous_due'), '৳150', __('parts.received_now')]);

    $order($page->set('form.paid_now', '600'), [__('parts.due'), '৳50', __('parts.due_after'), '৳200']);
    $order($page->set('form.paid_now', '650'), [__('parts.previous_due'), '৳150', __('parts.due_after'), '৳150']);
});

it('says nothing about a previous due when there is none', function () {
    $page = tillWith($this->shell)->assertDontSee(__('parts.previous_due'));
    $page->call('chooseCustomer', Customer::factory()->create()->id)->set('form.paid_now', '500')->assertDontSee(__('parts.previous_due'))->assertDontSee(__('parts.due_after'));
});
