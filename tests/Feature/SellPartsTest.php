<?php

use App\Actions\Parts\BuyParts;
use App\Actions\Parts\CorrectPartsPurchase;
use App\Actions\Parts\SellParts;
use App\Enums\AccountCode;
use App\Enums\Division;
use App\Enums\LogAction;
use App\Exceptions\BelowCostException;
use App\Livewire\Home;
use App\Livewire\Parts\SalePage;
use App\Livewire\Parts\SalesPage;
use App\Livewire\Parts\SellPage;
use App\Models\ActivityLog;
use App\Models\Customer;
use App\Models\JournalLine;
use App\Models\MoneyAccount;
use App\Models\Part;
use App\Models\PartSale;
use App\Models\ShopSetting;
use App\Models\User;
use App\Services\AccountsChecker;
use App\Services\LedgerService;
use App\Services\PartSaleCalculator;
use Carbon\CarbonImmutable;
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
    [$this->mobil, $this->shoe] = [Part::factory()->create(['name' => 'Mobil 4T']), Part::factory()->create(['name' => 'Brake shoe', 'sale_price' => '120'])];
    $this->purchase = buyParts([partRow($this->mobil, '100', '50000')], ['paid_now' => '50000']);
    $this->customer = Customer::factory()->create(['name' => 'Karim']);
});

afterEach(fn () => expect(app(AccountsChecker::class)->run())->toBe([]));

it('sells 40 at 650 with 20,000 received (golden step 7)', function () {
    $sale = sellParts([saleRow($this->mobil, '40', '650')], ['customer_id' => (string) $this->customer->id, 'paid_now' => '20,000']);

    expect($sale)->sale_no->toBe('B-00001')->total->toBe('26000.00')->and($sale->items->sole()->cost_total)->toBe('20000.00')
        ->and($this->cash->balance())->toBe('970000.00')
        ->and(app(LedgerService::class)->customerBalance($this->customer))->toBe('6000.00')->and(app(PartSaleCalculator::class)->due($sale))->toBe('6000.00')
        ->and($this->mobil->fresh())->qty_on_hand->toBe('60.000')->stock_value->toBe('30000.00')
        ->and(balanceOf(AccountCode::PartsStock))->toBe('30000.00')->and(balanceOf(AccountCode::PartsCost))->toBe('20000.00')->and(balanceOf(AccountCode::PartsSales))->toBe('26000.00');
    expect(JournalLine::query()->whereHas('entry', fn ($entry) => $entry->where('source_type', 'part_sale'))->pluck('division')->unique()->all())->toBe([Division::Parts]);
});

it('posts both discounts apart from the full price', function () {
    $sale = sellParts([saleRow($this->mobil, '10', '650', ['discount_type' => 'percent', 'discount_value' => '10'])], ['discount_type' => 'flat', 'discount_value' => '50', 'paid_now' => '5800']);

    expect($sale)->total->toBe('5800.00')->customer_id->toBeNull()
        ->and(balanceOf(AccountCode::PartsSales))->toBe('6500.00')->and(balanceOf(AccountCode::DiscountGiven))->toBe('-700.00')->and($this->cash->balance())->toBe('955800.00');
});

it('gives the last piece all the value that is left', function () {
    buyParts([partRow($this->shoe, '3', '100')]);
    $costs = array_map(fn (): string => sellParts([saleRow($this->shoe, '1', '120')], ['paid_now' => '120'])->items->sole()->cost_total, [1, 2, 3]);

    expect($costs)->toBe(['33.33', '33.34', '33.33'])->and($this->shoe->fresh())->qty_on_hand->toBe('0.000')->stock_value->toBe('0.00');
});

it('sells a part of a unit', function () {
    $sale = sellParts([saleRow($this->mobil, '1.5', '650')], ['paid_now' => '975']);
    expect($sale->items->sole()->cost_total)->toBe('750.00')->and($this->mobil->fresh()->qty_on_hand)->toBe('98.500');
});

it('refuses wrong sales', function (array $row, array $data, string $field) {
    $rows = $row === ['none'] ? [] : [[...saleRow($this->mobil, '1', '650'), ...$row]];
    Livewire::test(SellPage::class)->set('form', partSaleForm($rows, ['paid_now' => '', 'customer_id' => (string) $this->customer->id, ...$data]))->call('save')->assertHasErrors("form.{$field}");
    expect(PartSale::count())->toBe(0);
})->with([
    'nothing sold' => [['none'], [], 'items'],
    'more than the stock' => [['qty' => '100.001'], [], 'items.0.qty'],
    'no quantity' => [['qty' => '0'], [], 'items.0.qty'],
    'no price' => [['unit_price' => ''], [], 'items.0.unit_price'],
    'line discount above the price' => [['discount_type' => 'flat', 'discount_value' => '651'], [], 'items.0.discount_value'],
    'bill discount above the price' => [[], ['discount_type' => 'percent', 'discount_value' => '101'], 'discount_value'],
    'more received than the price' => [[], ['paid_now' => '651'], 'paid_now'],
    'baki without a customer' => [[], ['customer_id' => '', 'paid_now' => '649'], 'customer_id'],
    'in the future' => [[], ['date' => '2026-12-21'], 'date'],
    'too little to have a price' => [['qty' => '0.001', 'unit_price' => '1'], [], 'items.0.qty'],
]);

it('refuses a sale on a day before the goods came, and names it', function () {
    expect(fn () => sellParts([saleRow($this->mobil, '1', '650')], ['date' => '2026-12-01', 'paid_now' => '650']))
        ->toThrow(ValidationException::class, 'B-00001');
    expect(PartSale::count())->toBe(0);
});

it('allows baki only when the setting is on', function () {
    ShopSetting::current()->update(['parts_credit_allowed' => false]);
    $form = ['customer_id' => (string) $this->customer->id];

    expect(fn () => sellParts([saleRow($this->mobil, '1', '650')], [...$form, 'paid_now' => '600']))->toThrow(ValidationException::class);
    sellParts([saleRow($this->mobil, '1', '650')], [...$form, 'paid_now' => '650']);
    expect(PartSale::count())->toBe(1);
});

it('refuses a salesman below cost, logs it, and shows no cost', function (array $row, array $data) {
    $this->actingAs($this->salesman);
    $page = Livewire::test(SellPage::class)->set('form', partSaleForm([[...saleRow($this->mobil, '2', '650'), ...$row]], ['customer_id' => (string) $this->customer->id, ...$data]))
        ->call('save')->assertHasErrors('form.items.0.unit_price')->assertSee(__('parts.price_too_low'));

    expect($page->html().json_encode($page->snapshot))->not->toContain('৳500')->not->toContain('500.00')->not->toContain('50000')->not->toContain('50,000')
        ->and(ActivityLog::latest('id')->first())->action->toBe(LogAction::AccessRefused)->subject_type->toBe('part')->user_id->toBe($this->salesman->id)
        ->and(PartSale::count())->toBe(0);
})->with([
    'price' => [['unit_price' => '499.99'], []],
    'line discount' => [['discount_type' => 'flat', 'discount_value' => '300.01'], []],
    'bill discount' => [[], ['discount_type' => 'flat', 'discount_value' => '300.01']],
]);

it('lets a salesman change the price down to exactly the cost', function () {
    $this->actingAs($this->salesman);
    expect(sellParts([saleRow($this->mobil, '2', '500')], ['paid_now' => '1000']))->created_by->toBe($this->salesman->id);
});

it('checks each line on its own, so a good price cannot hide a bad one', function () {
    buyParts([partRow($this->shoe, '10', '1000')]);
    $this->actingAs($this->salesman);
    expect(fn () => sellParts([saleRow($this->mobil, '1', '5000'), saleRow($this->shoe, '1', '99')], ['paid_now' => '5099']))->toThrow(ValidationException::class);
});

it('asks the owner before a sale below cost, and marks it in the log', function () {
    expect(fn () => sellParts([saleRow($this->mobil, '2', '450')], ['paid_now' => '900'], acceptBelowCost: false))->toThrow(BelowCostException::class);

    $page = Livewire::test(SellPage::class)->set('form', partSaleForm([saleRow($this->mobil, '2', '450')], ['paid_now' => '900']))->call('save');
    expect($page->get('confirmMessage'))->toContain('৳100');
    $page->confirmNow()->assertHasNoErrors()->assertRedirect(route('parts.sales.show', PartSale::sole()));
    expect(PartSale::sole()->isBelowCost())->toBeTrue()->and(ActivityLog::where('summary_key', 'log.contract.below_cost')->count())->toBe(1);
});

it('sells the last piece to one of two people', function () {
    buyParts([partRow($this->shoe, '1', '100')]);
    $form = partSaleForm([saleRow($this->shoe, '1', '120')], ['paid_now' => '120']);
    $first = Livewire::test(SellPage::class)->set('form', $form)->call('save');
    $second = Livewire::test(SellPage::class)->set('form', $form)->call('save');
    $first->confirmNow()->assertHasNoErrors();
    $second->confirmNow()->assertHasErrors('form.items.0.qty')->assertSee(__('parts.not_enough', ['left' => '0']));

    expect(PartSale::count())->toBe(1);
});

it('saves a double tap once', function () {
    $id = (string) Str::uuid();
    $form = partSaleForm([saleRow($this->mobil, '1', '650')], ['paid_now' => '650']);
    app(SellParts::class)->handle($id, $form);
    app(SellParts::class)->handle($id, $form);
    expect(PartSale::count())->toBe(1);
});

it('adds a new customer inside the sale, or neither', function () {
    $new = ['name' => 'Rahim', 'phone' => '01811000002', 'nid' => '9999999999', 'address' => '', 'guarantor_name' => '', 'guarantor_phone' => ''];

    expect(fn () => sellParts([saleRow($this->mobil, '101', '650')], ['new_customer' => $new]))->toThrow(ValidationException::class)->and(Customer::count())->toBe(1);
    expect(sellParts([saleRow($this->mobil, '1', '650')], ['new_customer' => $new])->customer->name)->toBe('Rahim');
});

it('lets a salesman sell only today', function () {
    $this->actingAs($this->salesman);
    expect(fn () => sellParts([saleRow($this->mobil, '1', '650')], ['date' => '2026-12-19', 'paid_now' => '650']))->toThrow(ValidationException::class);
});

it('is filled in on the page, with the sums shown while typing', function () {
    $this->actingAs($this->salesman);
    $page = Livewire::test(SellPage::class)->set('partSearch', 'mobil')->call('addPart', $this->mobil->id)
        ->assertSet('form.items.0.unit_price', '650')->assertSet('form.items.0.qty', '1')
        ->set('form.items.0.qty', '10')->set('form.items.0.discount_type', 'percent')->set('form.items.0.discount_value', '10')
        ->set('form.discount_type', 'flat')->set('form.discount_value', '50')->assertSee('৳5,800')
        ->call('payAll')->assertSet('form.paid_now', '5800.00')->call('save')->assertHasNoErrors();

    expect($page->get('confirmMessage'))->toContain('৳5,800');
    $page->confirmNow()->assertHasNoErrors();
    expect(PartSale::sole())->total->toBe('5800.00')->paid_now->toBe('5800.00');
});

it('names the sale that stops a purchase from being deleted or made smaller', function () {
    $sale = sellParts([saleRow($this->mobil, '40', '650')], ['paid_now' => '26000']);
    $form = fn (string $qty): array => partsPurchaseForm([partRow($this->mobil, $qty, '50000')], ['supplier_id' => $this->purchase->supplier_id, 'paid_now' => '50000']);

    expect(fn () => correctDocument(CorrectPartsPurchase::class, $this->purchase, null))->toThrow(ValidationException::class, $sale->sale_no)
        ->and(fn () => correctDocument(CorrectPartsPurchase::class, $this->purchase, $form('39')))->toThrow(ValidationException::class, $sale->sale_no);
    correctDocument(CorrectPartsPurchase::class, $this->purchase, $form('40'));
    expect($sale->items()->sole()->cost_total)->toBe('50000.00')->and(balanceOf(AccountCode::PartsStock))->toBe('0.00');
});

it('works out later costs again when an older purchase is corrected or added', function () {
    $sale = sellParts([saleRow($this->mobil, '40', '650')], ['paid_now' => '26000']);
    app(BuyParts::class)->handle((string) Str::uuid(), partsPurchaseForm([partRow($this->mobil, '100', '60000')], ['date' => '2026-12-03', 'supplier_id' => $this->purchase->supplier_id]));

    expect($sale->items()->sole()->cost_total)->toBe('22000.00')->and(balanceOf(AccountCode::PartsCost))->toBe('22000.00')
        ->and($this->mobil->fresh())->qty_on_hand->toBe('160.000')->stock_value->toBe('88000.00');
});

it('shows sales to a salesman without cost or profit', function () {
    $sale = sellParts([saleRow($this->mobil, '7', '650')], ['customer_id' => (string) $this->customer->id]);
    Livewire::test(SalePage::class, ['partSale' => $sale])->assertSee('৳3,500')->assertSee('৳1,050');
    $this->actingAs($this->salesman);

    foreach ([route('parts.sales'), route('parts.sales.show', $sale)] as $address) {
        expect($this->get($address)->assertOk()->assertSee('B-00001')->getContent())->not->toContain('3,500')->not->toContain('3500')->not->toContain('1,050');
    }
    expect($sale->load('items')->toJson())->not->toContain('cost_total');
});

it('finds sales by number, customer and product, and counts them on Home', function () {
    sellParts([saleRow($this->mobil, '1', '650')], ['customer_id' => (string) $this->customer->id]);
    buyParts([partRow($this->shoe, '5', '500')]);
    sellParts([saleRow($this->shoe, '1', '120')], ['paid_now' => '120']);

    foreach (['b-00001', $this->customer->phone, 'mobil'] as $search) {
        Livewire::test(SalesPage::class)->set('search', $search)->assertSee('B-00001')->assertDontSee('B-00002');
    }
    Livewire::test(SalesPage::class)->set('show', 'baki')->assertSee('B-00001')->assertDontSee('B-00002');
    Livewire::test(Home::class)->assertSee('৳770');
});
