<?php

use App\Actions\Customers\CorrectCustomerPayment;
use App\Actions\Money\CloseDay;
use App\Actions\Parts\BuyParts;
use App\Actions\Parts\CorrectPartAdjustment;
use App\Actions\Parts\CorrectPartReturn;
use App\Actions\Parts\CorrectPartSale;
use App\Actions\Parts\CorrectPartsPurchase;
use App\Enums\AccountCode;
use App\Livewire\Parts\EditPartAdjustmentPage;
use App\Livewire\Parts\EditPartReturnPage;
use App\Livewire\Parts\EditPartSalePage;
use App\Models\Brand;
use App\Models\Customer;
use App\Models\CustomerPayment;
use App\Models\DayCloseCount;
use App\Models\MoneyAccount;
use App\Models\Operation;
use App\Models\Part;
use App\Models\PartAdjustment;
use App\Models\PartReturn;
use App\Models\PartSale;
use App\Models\PartSaleWaiver;
use App\Models\User;
use App\Services\AccountsChecker;
use App\Services\LedgerService;
use App\Services\PartSaleCalculator;
use App\Support\Money;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-20 11:00', 'Asia/Dhaka'));
    $this->actingAs($this->owner = User::factory()->owner()->create());
    $this->cash = MoneyAccount::query()->orderBy('id')->firstOrFail();
    recordMoney('owner_in', '1000000', ['date' => '2026-12-01']);
    $this->mobil = Part::factory()->create(['name' => 'Mobil 4T']);
    $this->purchase = buyParts([partRow($this->mobil, '100', '50000')], ['date' => '2026-12-10', 'paid_now' => '50000']);
    $this->customer = Customer::factory()->create();
    $this->percent = ['discount_type' => 'percent', 'discount_value' => '10'];
    $this->sale = sellParts([saleRow($this->mobil, '10', '650', $this->percent)], ['customer_id' => (string) $this->customer->id, 'paid_now' => '5000']);
    $this->form = fn (string $qty, array $data = []): array => partSaleForm([saleRow($this->mobil, $qty, '650', $this->percent)], ['customer_id' => (string) $this->customer->id, 'paid_now' => '5000', ...$data]);
    $this->due = fn (): string => app(PartSaleCalculator::class)->due($this->sale);
});

afterEach(fn () => expect(app(AccountsChecker::class)->run())->toBe([]));

it('works out percent, baki, stock and cost again when a sale is corrected', function () {
    $later = sellParts([saleRow($this->mobil, '1', '650')], ['paid_now' => '650']);
    correctDocument(CorrectPartSale::class, $this->sale, ($this->form)('20'));

    expect($this->sale->fresh()->total)->toBe('11700.00')->and($this->sale->items()->sole())->discount_amount->toBe('1300.00')->cost_total->toBe('10000.00')
        ->and(($this->due)())->toBe('6700.00')->and($this->mobil->fresh()->qty_on_hand)->toBe('79.000')->and($later->items()->sole()->cost_total)->toBe('500.00');
});

it('shows and updates the close of an old day when its sale is corrected', function () {
    app(CloseDay::class)->handle((string) Str::uuid(), (int) Operation::max('id'), '2026-12-20', [$this->cash->id => $this->cash->balance()]);
    $this->travel(2)->days();
    $page = Livewire::test(EditPartSalePage::class, ['partSale' => $this->sale])->set('form.paid_now', '4000')->set('form.reason', 'ভুল')->call('previewChange')->assertHasNoErrors();
    expect($page->get('preview')['closes'])->toHaveCount(1)->and($page->get('preview')['closes'][0]['after'])->toBe('1000.00');
    $page->confirmPreviewNow()->assertHasNoErrors();
    expect(DayCloseCount::sole()->difference)->toBe('1000.00');
});

it('refuses a sale smaller than its payments or its returns', function () {
    receivePartsBaki($this->sale, '500');
    expect(fn () => correctDocument(CorrectPartSale::class, $this->sale, ($this->form)('9')))->toThrow(ValidationException::class, $this->sale->sale_no);
    returnParts($this->sale, [returnRow($this->mobil, '6', '0')]);
    expect(fn () => correctDocument(CorrectPartSale::class, $this->sale, ($this->form)('5', ['paid_now' => '0'])))->toThrow(ValidationException::class, 'Mobil 4T');
});

it('refuses to move a sale after its payment or its return', function (string $event) {
    $this->travel(2)->days();
    $event === 'payment' ? receivePartsBaki($this->sale, '100', '2026-12-21') : returnParts($this->sale, [returnRow($this->mobil, '1', '1')], ['date' => '2026-12-21']);
    expect(fn () => correctDocument(CorrectPartSale::class, $this->sale, ($this->form)('10', ['date' => '2026-12-22'])))->toThrow(ValidationException::class);
})->with(['payment', 'return']);

it('moves the baki and payments when the customer is corrected', function () {
    receivePartsBaki($this->sale, '100');
    $right = Customer::factory()->create();
    correctDocument(CorrectPartSale::class, $this->sale, ($this->form)('10', ['customer_id' => (string) $right->id]));
    expect(app(LedgerService::class)->customerBalance($this->customer))->toBe('0.00')->and(app(LedgerService::class)->customerBalance($right))->toBe('750.00');
});

it('changes the share of the discount on a return when the sale is corrected', function () {
    $return = returnParts($this->sale, [returnRow($this->mobil, '5', '2925')]);
    correctDocument(CorrectPartSale::class, $this->sale, partSaleForm([saleRow($this->mobil, '10', '650')], ['customer_id' => (string) $this->customer->id, 'paid_now' => '5000']));
    expect($return->items()->sole()->discount)->toBe('0.00')->and(balanceOf(AccountCode::DiscountGiven))->toBe('0.00');
});

it('deletes a sale together with its payments and maf, listed first', function () {
    receivePartsBaki($this->sale, '100');
    waiveParts($this->sale, '50');
    $page = Livewire::test(EditPartSalePage::class, ['partSale' => $this->sale])->set('form.reason', 'ভুল')->call('previewDelete')
        ->assertSee('R-00001')->assertSee(__('enums.item_type.part_sale_waiver'))->assertSee(__('parts.use_return'));
    $page->confirmPreviewNow()->assertHasNoErrors();

    foreach ([PartSale::class, CustomerPayment::class, PartSaleWaiver::class] as $model) {
        expect($model::query()->standing()->count())->toBe(0);
    }
    expect($this->mobil->fresh())->qty_on_hand->toBe('100.000')->stock_value->toBe('50000.00')->and($this->cash->balance())->toBe('950000.00')->and(balanceOf(AccountCode::PartsSales))->toBe('0.00');
});

it('does not delete a sale while a return stands on it', function () {
    $return = returnParts($this->sale, [returnRow($this->mobil, '1', '585')]);
    expect(fn () => correctDocument(CorrectPartSale::class, $this->sale, null))->toThrow(ValidationException::class, __('parts.has_return', ['date' => '20/12/2026']));
    correctDocument(CorrectPartReturn::class, $return, null);
    correctDocument(CorrectPartSale::class, $this->sale, null);
    expect(PartSale::query()->standing()->count())->toBe(0)->and(PartReturn::query()->standing()->count())->toBe(0);
});

it('corrects and deletes a return', function () {
    $return = returnParts($this->sale, [returnRow($this->mobil, '4', '2340')]);
    expect($return->refund)->toBe('1490.00');
    Livewire::test(EditPartReturnPage::class, ['partReturn' => $return])->assertSet('form.items.0.qty', '4')->set('form.items.0.qty', '2')->assertSet('form.items.0.value', '1170.00')
        ->set('form.items.0.back_to_stock', '0')->set('form.reason', 'ভুল')->call('previewChange')->assertHasNoErrors()->confirmPreviewNow()->assertHasNoErrors();
    expect($return->fresh()->value)->toBe('1170.00')->and($return->fresh()->refund)->toBe('320.00')->and($this->mobil->fresh()->qty_on_hand)->toBe('90.000');

    correctDocument(CorrectPartReturn::class, $return->fresh(), null);
    expect(($this->due)())->toBe('850.00')->and($this->cash->balance())->toBe('955000.00');
});

it('refuses to delete a payment that was given back', function () {
    $payment = receivePartsBaki($this->sale, '850');
    returnParts($this->sale, [returnRow($this->mobil, '10', '5850')]);
    expect(fn () => correctDocument(CorrectCustomerPayment::class, $payment, null))->toThrow(ValidationException::class, $this->sale->sale_no);
});

it('corrects and deletes a count and damage', function () {
    $count = adjustStock($this->mobil, 'count', '80');
    Livewire::test(EditPartAdjustmentPage::class, ['partAdjustment' => $count])->assertSet('form.qty', '80')->set('form.qty', '85')->set('form.reason', 'ভুল')
        ->call('previewChange')->assertHasNoErrors()->confirmPreviewNow()->assertHasNoErrors();
    expect($count->fresh())->qty_change->toBe('-5.000')->value_change->toBe('-2500.00');

    $other = Part::factory()->create();
    buyParts([partRow($other, '10', '100')], ['date' => '2026-12-10']);
    correctDocument(CorrectPartAdjustment::class, $count->fresh(), ['date' => '2026-12-20', 'part_id' => (string) $other->id, 'kind' => 'damage', 'qty' => '2', 'note' => '']);
    expect($count->fresh())->counted_qty->toBeNull()->and($this->mobil->fresh()->qty_on_hand)->toBe('90.000')->and($other->fresh()->qty_on_hand)->toBe('8.000');

    correctDocument(CorrectPartAdjustment::class, $count->fresh(), null);
    expect($other->fresh()->stock_value)->toBe('100.00')->and(balanceOf(AccountCode::StockLoss))->toBe('0.00');
});

it('gives the same books when an old purchase is corrected later as when it was right at first', function () {
    $steps = function (string $total): array {
        $part = Part::factory()->create();
        $purchase = buyParts([partRow($part, '30', $total)], ['date' => '2026-12-11', 'supplier_id' => $this->purchase->supplier_id]);
        $sale = sellParts([saleRow($part, '7', '90')], ['date' => '2026-12-12', 'customer_id' => (string) $this->customer->id, 'paid_now' => '100']);
        returnParts($sale, [returnRow($part, '3', '270')], ['date' => '2026-12-13']);
        app(BuyParts::class)->handle((string) Str::uuid(), partsPurchaseForm([partRow($part, '11', '777')], ['date' => '2026-12-14', 'supplier_id' => $this->purchase->supplier_id]));
        adjustStock($part, 'count', '35', ['date' => '2026-12-15']);
        adjustStock($part, 'damage', '1.5', ['date' => '2026-12-16']);
        sellParts([saleRow($part, '33', '95')], ['date' => '2026-12-17', 'paid_now' => '3135']);
        returnParts(null, [returnRow($part, '1', '80')], ['date' => '2026-12-18']);
        sellParts([saleRow($part, '1.5', '95')], ['date' => '2026-12-19', 'paid_now' => '142.5']);

        return [$part, $purchase];
    };
    $books = function (Part $part): array {
        $costs = DB::table('part_sale_items')->where('part_id', $part->id)->orderBy('id')->pluck('cost_total')
            ->concat(DB::table('part_return_items')->where('part_id', $part->id)->orderBy('id')->pluck('cost'))
            ->concat(PartAdjustment::query()->where('part_id', $part->id)->orderBy('id')->pluck('value_change'))->all();

        return [$costs, $part->fresh()->only(['qty_on_hand', 'stock_value'])];
    };

    $change = function (array $before): array {
        $after = bookBalances();

        return array_filter(array_map(fn (string $key): string => Money::sub($after[$key], $before[$key] ?? '0'), array_combine(array_keys($after), array_keys($after))), fn (string $amount): bool => ! Money::isZero($amount));
    };

    $start = bookBalances();
    [$right] = $steps('1833.33');
    $expected = $change($start);
    $start = bookBalances();
    [$wrong, $purchase] = $steps('999.99');
    expect($change($start))->not->toBe($expected);
    correctDocument(CorrectPartsPurchase::class, $purchase, partsPurchaseForm([partRow($wrong, '30', '1833.33')], ['date' => '2026-12-11', 'supplier_id' => $this->purchase->supplier_id]));

    expect($books($wrong))->toBe($books($right))->and($change($start))->toEqual($expected)
        ->and($wrong->fresh())->qty_on_hand->toBe('0.000')->stock_value->toBe('0.00');
});

it('opens the edit pages only for the owner', function () {
    $return = returnParts($this->sale, [returnRow($this->mobil, '1', '1')]);
    $count = adjustStock($this->mobil, 'damage', '1');
    $pages = [route('parts.sales.edit', $this->sale), route('parts.returns.edit', $return), route('parts.count.edit', $count)];
    foreach ($pages as $page) {
        $this->get($page)->assertOk();
    }
    $this->actingAs(User::factory()->create());
    foreach ($pages as $page) {
        $this->get($page)->assertForbidden();
    }
    $this->get(route('parts.sales.show', $this->sale))->assertOk()->assertDontSee(route('parts.sales.edit', $this->sale));
});

it('posts nothing for a count that turns out to be right after an old purchase is corrected', function () {
    $part = Part::factory()->create();
    $purchase = buyParts([partRow($part, '10', '5000')]);
    $count = adjustStock($part, 'count', '12');
    correctDocument(CorrectPartsPurchase::class, $purchase, partsPurchaseForm([partRow($part, '12', '6000')], ['supplier_id' => $purchase->supplier_id]));
    expect($count->fresh()->value_change)->toBe('0.00')->and($part->fresh()->stock_value)->toBe('6000.00')->and(balanceOf(AccountCode::StockLoss))->toBe('0.00');
});

it('takes back damaged goods for nothing', function () {
    $part = Part::factory()->create();
    buyParts([partRow($part, '10', '5000')]);
    $sale = sellParts([saleRow($part, '2', '650')], ['paid_now' => '1300']);
    returnParts($sale, [returnRow($part, '1', '0', false)]);
    expect($part->fresh()->stock_value)->toBe('4000.00')->and(balanceOf(AccountCode::PartsStock))->toBe('49000.00')->and(balanceOf(AccountCode::PartsSales))->toBe('7800.00');
});

it('says which product is short when an old purchase becomes too small', function () {
    $part = Part::factory()->create(['name' => 'Oil filter', 'brand_id' => Brand::query()->create(['name' => 'Denso', 'used_for' => 'parts', 'is_active' => true])->id]);
    $other = Part::factory()->create();
    $purchase = buyParts([partRow($part, '10', '5000'), partRow($other, '10', '100')]);
    sellParts([saleRow($part, '8', '650')], ['paid_now' => '5200']);
    expect(fn () => correctDocument(CorrectPartsPurchase::class, $purchase, partsPurchaseForm([partRow($part, '7', '5000'), partRow($other, '10', '100')], ['supplier_id' => $purchase->supplier_id])))
        ->toThrow(ValidationException::class, 'Oil filter Denso');
});

it('keeps the customer of a bill whose baki was changed later', function () {
    $sale = sellParts([saleRow($this->mobil, '2', '650')], ['customer_id' => (string) $this->customer->id, 'paid_now' => '0']);
    returnParts($sale, [returnRow($this->mobil, '1', '650')]);
    expect(fn () => correctDocument(CorrectPartSale::class, $sale, partSaleForm([saleRow($this->mobil, '2', '650')], ['paid_now' => '1300'])))
        ->toThrow(ValidationException::class, __('parts.changed_baki_needs_customer'));
});
