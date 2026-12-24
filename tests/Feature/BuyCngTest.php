<?php

use App\Actions\Cng\AddUnitCost;
use App\Actions\Cng\BuyCng;
use App\Actions\Cng\CorrectPurchase;
use App\Actions\Cng\CorrectUnitCost;
use App\Enums\AccountCode;
use App\Enums\UnitStatus;
use App\Exceptions\BelowZeroException;
use App\Livewire\Cng\BuyPage;
use App\Livewire\Cng\EditPurchasePage;
use App\Livewire\Cng\EditUnitCostPage;
use App\Livewire\Cng\StockPage;
use App\Livewire\Cng\UnitPage;
use App\Models\ActivityLog;
use App\Models\Brand;
use App\Models\CngUnit;
use App\Models\CngUnitCost;
use App\Models\MoneyAccount;
use App\Models\Purchase;
use App\Models\Supplier;
use App\Models\User;
use App\Services\AccountsChecker;
use App\Services\LedgerService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;

beforeEach(function () {
    $this->actingAs(User::factory()->owner()->create());
    $this->cash = MoneyAccount::query()->orderBy('id')->firstOrFail();
    recordMoney('owner_in', '1000000', ['date' => '2026-12-01']);
});

afterEach(fn () => expect(app(AccountsChecker::class)->run())->toBe([]));

/** @return list<string> */
function unitCosts(Purchase $purchase): array
{
    return $purchase->units()->orderBy('id')->pluck('total_cost')->all();
}

it('buys a CNG part paid, with transport (golden step 2)', function () {
    $purchase = buyCng([cngRow(['price' => '4,40,000'])], ['paid_now' => '3,00,000', 'extra_cost' => '10000']);
    $unit = $purchase->units->sole();

    expect($purchase->purchase_no)->toBe('P-00001')
        ->and($unit)->total_cost->toBe('450000.00')->status->toBe(UnitStatus::InStock)
        ->and(app(LedgerService::class)->supplierBalance($purchase->supplier))->toBe('140000.00')
        ->and($this->cash->balance())->toBe('690000.00')
        ->and(balanceOf(AccountCode::CngStock))->toBe('450000.00');
});

it('shares the extra cost, and the last CNG takes the rounding', function () {
    expect(unitCosts(buyCng([cngRow(), cngRow(), cngRow()], ['extra_cost' => '100'])))->toBe(['1033.33', '1033.33', '1033.34']);
});

it('keeps a typed share and splits the rest', function () {
    expect(unitCosts(buyCng([cngRow(['extra_share' => '60']), cngRow(), cngRow()], ['extra_cost' => '100'])))->toBe(['1060.00', '1020.00', '1020.00']);
});

it('refuses shares that do not add up', function (array $shares) {
    $rows = array_map(fn (string $share): array => cngRow(['extra_share' => $share]), $shares);
    expect(fn () => buyCng($rows, ['extra_cost' => '100']))->toThrow(ValidationException::class);
})->with([[['60', '30']], [['110', '']]]);

it('pays from cash and bank together', function () {
    $bank = addMoneyAccount('City Bank', 'bank');
    recordMoney('owner_in', '500', ['date' => '2026-12-01', 'money_account_id' => $bank->id]);
    buyCng([cngRow()], ['paid_now' => '900', 'paid_lines' => [['money_account_id' => $this->cash->id, 'amount' => '600'], ['money_account_id' => $bank->id, 'amount' => '300']]]);

    expect($this->cash->balance())->toBe('999400.00')->and($bank->balance())->toBe('200.00');
});

it('refuses payment lines that do not add up or repeat an account', function (string $first, string $second, bool $same) {
    $other = $same ? $this->cash : addMoneyAccount();
    expect(fn () => buyCng([cngRow()], ['paid_now' => '900', 'paid_lines' => [['money_account_id' => $this->cash->id, 'amount' => $first], ['money_account_id' => $other->id, 'amount' => $second]]]))
        ->toThrow(ValidationException::class);
    expect(Purchase::count())->toBe(0);
})->with([['600', '200', false], ['600', '300', true], ['900', '0', false]]);

it('leaves an advance when more than the price is paid, and says so first', function () {
    $supplier = Supplier::factory()->create();
    $page = Livewire::test(BuyPage::class)->set('form', purchaseForm([cngRow()], ['supplier_id' => $supplier->id, 'paid_now' => '1500']))->call('save');
    expect($page->get('confirmMessage'))->toContain(__('cng.leaves_advance', ['amount' => '৳500']));

    $page->confirmNow()->assertHasNoErrors();
    expect(app(LedgerService::class)->supplierBalance($supplier))->toBe('-500.00');
});

it('knows the same chassis and engine in any spelling', function (string $field) {
    buyCng([cngRow([$field => 'AB-12 34'])]);

    expect(fn () => buyCng([cngRow([$field => 'ab1234'])]))->toThrow(ValidationException::class)
        ->and(fn () => buyCng([cngRow([$field => 'X 1']), cngRow([$field => 'x-১'])]))->toThrow(ValidationException::class)
        ->and(Purchase::count())->toBe(1);
})->with(['chassis_no', 'engine_no']);

it('refuses missing details', function (array $row, array $data, string $field) {
    Livewire::test(BuyPage::class)->set('form', purchaseForm([cngRow($row)], $data))->call('save')->assertHasErrors("form.{$field}");
})->with([
    [['chassis_no' => ' - '], [], 'units.0.chassis_no'],
    [['engine_no' => ''], [], 'units.0.engine_no'],
    [['brand_id' => ''], [], 'units.0.brand_id'],
    [['model_id' => ''], [], 'units.0.model_id'],
    [['price' => '0'], [], 'units.0.price'],
    [[], ['supplier_id' => ''], 'supplier_id'],
    [[], ['date' => '2099-01-01'], 'date'],
    [[], ['paid_now' => 'abc'], 'paid_now'],
]);

it('refuses a model of another brand', function () {
    $other = Brand::query()->create(['name' => 'TVS', 'used_for' => 'cng', 'is_active' => true]);
    expect(fn () => buyCng([cngRow(['brand_id' => $other->id])]))->toThrow(ValidationException::class);
});

it('asks before an account goes below zero', function () {
    expect(fn () => buyCng([cngRow(['price' => '2000000'])], ['paid_now' => '2000000'], acceptBelowZero: false))->toThrow(BelowZeroException::class);

    $supplier = Supplier::factory()->create();
    $page = Livewire::test(BuyPage::class)->set('form', purchaseForm([cngRow(['price' => '2000000'])], ['supplier_id' => $supplier->id, 'paid_now' => '2000000']))->call('save')->confirmNow();
    expect(Purchase::count())->toBe(0);
    $page->confirmNow();
    expect(Purchase::count())->toBe(1);
});

it('saves a double tap once', function () {
    $id = (string) Str::uuid();
    $form = purchaseForm([cngRow()], ['supplier_id' => Supplier::factory()->create()->id]);
    app(BuyCng::class)->handle($id, $form);
    app(BuyCng::class)->handle($id, $form);

    expect(Purchase::count())->toBe(1)->and(CngUnit::count())->toBe(1);
});

it('frees the chassis of a deleted purchase', function () {
    $purchase = buyCng([cngRow(['chassis_no' => 'AB1'])], ['paid_now' => '1000']);
    correctDocument(CorrectPurchase::class, $purchase, null);

    expect($purchase->fresh()->isCancelled())->toBeTrue()->and(CngUnit::sole()->status)->toBe(UnitStatus::Cancelled)
        ->and($this->cash->balance())->toBe('1000000.00');
    buyCng([cngRow(['chassis_no' => 'AB1'])]);
    expect(CngUnit::count())->toBe(2);
});

it('gives the same books after a correction as entering it right at first', function () {
    $right = Supplier::factory()->create();
    $bank = addMoneyAccount('City Bank', 'bank');
    $rows = [cngRow(['chassis_no' => 'A1']), cngRow(['chassis_no' => 'A2'])];
    $clean = ['supplier_id' => $right->id, 'date' => '2026-12-05', 'extra_cost' => '51', 'paid_now' => '700', 'paid_lines' => [['money_account_id' => $this->cash->id, 'amount' => '500'], ['money_account_id' => $bank->id, 'amount' => '200']]];

    $purchase = buyCng([cngRow(['price' => '900', 'chassis_no' => 'B9']), cngRow(['chassis_no' => 'B8'])], ['paid_now' => '100']);
    $ids = $purchase->units()->orderBy('id')->pluck('id');
    correctDocument(CorrectPurchase::class, $purchase, purchaseForm([[...$rows[0], 'id' => $ids[0]], [...$rows[1], 'id' => $ids[1]]], $clean));
    [$books, $costs] = [bookBalances(), unitCosts($purchase)];
    correctDocument(CorrectPurchase::class, $purchase, null);

    $again = buyCng($rows, $clean);
    expect($books)->toBe(bookBalances())->and($costs)->toBe(unitCosts($again))->and($costs)->toBe(['1025.50', '1025.50']);
});

it('can swap the chassis numbers of two CNGs, add one and remove one', function () {
    $purchase = buyCng([cngRow(['chassis_no' => 'A1']), cngRow(['chassis_no' => 'A2']), cngRow(['chassis_no' => 'A3'])], ['extra_cost' => '100']);
    [$one, $two, $three] = $purchase->units()->orderBy('id')->get()->all();
    $page = Livewire::test(EditPurchasePage::class, ['purchase' => $purchase])
        ->set('form.units.0.chassis_no', 'A2')->set('form.units.1.chassis_no', 'A1')->call('removeUnit', 2)
        ->set('form.reason', 'ভুল')->call('previewChange')->assertHasNoErrors()->confirmPreviewNow()->assertHasNoErrors();

    expect($one->fresh()->chassis_no)->toBe('A2')->and($two->fresh()->chassis_no)->toBe('A1')
        ->and($three->fresh()->status)->toBe(UnitStatus::Cancelled)->and($two->fresh()->total_cost)->toBe('1050.00');
    expect(ActivityLog::latest('id')->first()->reason)->toBe('ভুল');
});

it('adds a cost to a CNG in stock, corrects it and deletes it', function () {
    $unit = buyCng([cngRow()])->units->sole();
    $page = Livewire::test(UnitPage::class, ['cngUnit' => $unit])->set('form.name', 'Registration')->set('form.amount', '200')->call('save')->confirmNow()->assertHasNoErrors();
    $cost = CngUnitCost::sole();

    expect($unit->fresh()->total_cost)->toBe('1200.00')->and($this->cash->balance())->toBe('999800.00')->and(balanceOf(AccountCode::CngStock))->toBe('1200.00');

    Livewire::test(EditUnitCostPage::class, ['cngUnitCost' => $cost])->set('form.amount', '150')->set('form.reason', 'ভুল')->call('previewChange')->confirmPreviewNow()->assertHasNoErrors();
    expect($unit->fresh()->total_cost)->toBe('1150.00');

    expect(fn () => correctDocument(CorrectPurchase::class, $unit->purchase, null))->toThrow(ValidationException::class);
    correctDocument(CorrectUnitCost::class, $cost, null);
    expect($unit->fresh()->total_cost)->toBe('1000.00')->and($this->cash->balance())->toBe('1000000.00');
    correctDocument(CorrectPurchase::class, $unit->purchase, null);
});

it('refuses a cost before the purchase, and a purchase after its cost', function () {
    $purchase = buyCng([cngRow()], ['date' => '2026-12-05']);
    $unit = $purchase->units->sole();
    $cost = ['name' => 'Repair', 'amount' => '100', 'date' => '2026-12-04', 'lines' => [['money_account_id' => $this->cash->id, 'amount' => '']]];

    expect(fn () => app(AddUnitCost::class)->handle((string) Str::uuid(), $unit->id, $cost))->toThrow(ValidationException::class);
    app(AddUnitCost::class)->handle((string) Str::uuid(), $unit->id, [...$cost, 'date' => '2026-12-06']);

    $form = purchaseForm([[...cngRow(), 'id' => $unit->id]], ['supplier_id' => $purchase->supplier_id, 'date' => '2026-12-07']);
    expect(fn () => correctDocument(CorrectPurchase::class, $purchase, $form))->toThrow(ValidationException::class);
});

it('shows a salesman the stock but no cost', function () {
    $purchase = buyCng([cngRow(['price' => '437219', 'chassis_no' => 'CH77'])], ['extra_cost' => '1111']);
    $unit = $purchase->units->sole();
    Livewire::test(StockPage::class)->assertSee('CH77')->assertSee('৳4,38,330');
    $this->actingAs(User::factory()->create());

    foreach ([route('cng.stock'), route('cng.stock.show', $unit)] as $address) {
        $html = $this->get($address)->assertOk()->assertSee('CH77')->getContent();
        expect($html)->not->toContain('438330')->not->toContain('437219')->not->toContain('4,38,330')->not->toContain('4,37,219')->not->toContain($purchase->supplier->name);
    }

    $this->get(route('cng.buy'))->assertForbidden();
    $this->get(route('cng.purchases.edit', $purchase))->assertForbidden();
    Livewire::test(UnitPage::class, ['cngUnit' => $unit])->call('save')->assertForbidden();
    expect(fn () => buyCng([cngRow()]))->toThrow(AuthorizationException::class);
});

it('finds a CNG by chassis, engine and brand', function (string $search) {
    buyCng([cngRow(['chassis_no' => 'MD-2A 11', 'engine_no' => 'ENG 55']), cngRow(['chassis_no' => 'ZZ9', 'engine_no' => 'QQ8'])]);

    Livewire::test(StockPage::class)->set('search', $search)->assertSee('MD-2A 11')->assertDontSee('ZZ9');
})->with(['md2a', 'eng-55', '2A 11']);
