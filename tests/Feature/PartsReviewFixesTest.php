<?php

use App\Actions\Parts\CorrectPartsPurchase;
use App\Enums\AccountCode;
use App\Exceptions\BelowCostException;
use App\Livewire\Parts\SalesPage;
use App\Models\Customer;
use App\Models\Part;
use App\Models\PartSale;
use App\Models\PartSaleItem;
use App\Models\User;
use App\Services\AccountsChecker;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-20 11:00', 'Asia/Dhaka'));
    $this->actingAs(User::factory()->owner()->create());
    $this->part = Part::factory()->create();
    $this->readSales = function (callable $work): int {
        $read = 0;
        Event::listen('eloquent.retrieved: '.PartSaleItem::class, function () use (&$read): void {
            $read++;
        });
        $work();

        return $read;
    };
});

afterEach(fn () => expect(app(AccountsChecker::class)->run())->toBe([]));

it('enters a sale that was missed before a count, and takes it off the loss', function () {
    buyParts([partRow($this->part, '10', '5000')], ['date' => '2026-12-15']);
    $count = adjustStock($this->part, 'count', '0', ['date' => '2026-12-19']);
    expect(balanceOf(AccountCode::StockLoss))->toBe('5000.00');

    $sale = sellParts([saleRow($this->part, '10', '650')], ['date' => '2026-12-17', 'paid_now' => '6500']);
    expect($sale->items()->sole()->cost_total)->toBe('5000.00')->and($count->fresh()->qty_change)->toBe('0.000')->and(balanceOf(AccountCode::StockLoss))->toBe('0.00')
        ->and($this->part->fresh()->qty_on_hand)->toBe('0.000');
});

it('enters damage that was missed before a count', function () {
    buyParts([partRow($this->part, '10', '5000')], ['date' => '2026-12-15']);
    adjustStock($this->part, 'count', '0', ['date' => '2026-12-19']);
    adjustStock($this->part, 'damage', '4', ['date' => '2026-12-17']);
    expect(balanceOf(AccountCode::StockLoss))->toBe('5000.00')->and($this->part->fresh()->qty_on_hand)->toBe('0.000');
});

it('asks about a missed sale below the cost of its own day', function () {
    buyParts([partRow($this->part, '10', '5000')], ['date' => '2026-12-15']);
    adjustStock($this->part, 'count', '0', ['date' => '2026-12-19']);
    expect(fn () => sellParts([saleRow($this->part, '10', '499')], ['date' => '2026-12-17', 'paid_now' => '4990'], false))->toThrow(BelowCostException::class);
});

it('does not sell on a day what was bought later, or what a later sale needs', function () {
    buyParts([partRow($this->part, '10', '5000')], ['date' => '2026-12-15']);
    expect(fn () => sellParts([saleRow($this->part, '1', '650')], ['date' => '2026-12-14', 'paid_now' => '650']))->toThrow(ValidationException::class);
    sellParts([saleRow($this->part, '8', '650')], ['date' => '2026-12-18', 'paid_now' => '5200']);
    expect(fn () => sellParts([saleRow($this->part, '3', '650')], ['date' => '2026-12-16', 'paid_now' => '1950']))->toThrow(ValidationException::class)
        ->and(PartSale::count())->toBe(1);
});

it('does not read earlier sales again for a new sale, purchase or damage', function () {
    buyParts([partRow($this->part, '100', '50000')]);
    foreach (range(1, 8) as $ignored) {
        sellParts([saleRow($this->part, '1', '650')], ['paid_now' => '650']);
    }

    expect(($this->readSales)(function () {
        sellParts([saleRow($this->part, '3', '650')], ['paid_now' => '1950']);
        buyParts([partRow($this->part, '7', '4000')], ['date' => '2026-12-20']);
        adjustStock($this->part, 'damage', '1');
    }))->toBeLessThan(8);
});

it('still works out every later cost when something is added to an earlier day', function () {
    buyParts([partRow($this->part, '10', '5000')], ['date' => '2026-12-15']);
    $sale = sellParts([saleRow($this->part, '5', '900')], ['paid_now' => '4500']);
    buyParts([partRow($this->part, '10', '7000')], ['date' => '2026-12-16']);
    expect($sale->items()->sole()->cost_total)->toBe('3000.00')->and($this->part->fresh()->stock_value)->toBe('9000.00');
});

it('gives back the cost of a return by itself, and after the stock was empty', function () {
    $purchase = buyParts([partRow($this->part, '3', '1000')], ['date' => '2026-12-15']);
    $sale = sellParts([saleRow($this->part, '3', '650')], ['customer_id' => (string) Customer::factory()->create()->id, 'paid_now' => '1950']);
    returnParts($sale, [returnRow($this->part, '1', '650')]);
    returnParts($sale, [returnRow($this->part, '2', '1300')]);
    expect($this->part->fresh()->stock_value)->toBe('1000.00');
    correctDocument(CorrectPartsPurchase::class, $purchase, partsPurchaseForm([partRow($this->part, '3', '2000')], ['date' => '2026-12-15', 'supplier_id' => $purchase->supplier_id]));
    expect($this->part->fresh()->stock_value)->toBe('2000.00');
});

it('shows the totals of more bills than one query can name', function () {
    buyParts([partRow($this->part, '10', '5000')]);
    $sale = sellParts([saleRow($this->part, '1', '650')], ['customer_id' => (string) Customer::factory()->create()->id, 'paid_now' => '50']);
    DB::statement("insert into part_sales (sale_no, customer_id, discount_value, discount_amount, total, paid_now, date, created_by)
        select 'X-' || n, customer_id, 0, 0, 10, 0, date, created_by from part_sales, generate_series(1, 17000) n");
    Livewire::test(SalesPage::class)->assertSee('৳1,70,650')->assertSee('৳1,70,600');
    PartSale::query()->whereKeyNot($sale->id)->delete();
});
