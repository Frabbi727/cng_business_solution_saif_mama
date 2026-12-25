<?php

use App\Livewire\Home;
use App\Models\Customer;
use App\Models\Part;
use App\Models\Staff;
use App\Models\User;
use App\Services\AccountsChecker;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-20 11:00', 'Asia/Dhaka'));
    $this->actingAs(User::factory()->owner()->create());
    recordMoney('owner_in', '100000');
    $this->mobil = Part::factory()->create(['name' => 'Mobil Super', 'min_stock' => '6']);
    buyParts([partRow($this->mobil, '10', '5000')]);
    $this->sale = sellParts([saleRow($this->mobil, '4', '650')], ['customer_id' => (string) Customer::factory()->create()->id, 'paid_now' => '2000']);
    returnParts($this->sale, [returnRow($this->mobil, '1', '650')]);
    adjustStock($this->mobil, 'damage', '1');
    $this->staff = Staff::factory()->create(['name' => 'Jamal']);
    giveAdvance($this->staff, '3000');
    recordExpense('12000', ['staff_id' => (string) $this->staff->id, 'advance_used' => '1000', 'pay' => 'part', 'paid_now' => '5000']);
});

it('finds each planted fault', function (string $sql, string $key) {
    expect(app(AccountsChecker::class)->run())->toBe([]);
    DB::statement($sql);
    expect(array_column(app(AccountsChecker::class)->run(), 'key'))->toContain($key);
})->with([
    'parts baki' => ['update part_sales set paid_now = paid_now - 1', 'cng.check_baki_differs'],
    'stock value' => ['update parts set stock_value = stock_value + 1', 'parts.check_stock_differs'],
    'quantity' => ['update parts set qty_on_hand = qty_on_hand + 1', 'cng.check_replay_differs'],
    'cost of a sale' => ['update part_sale_items set cost_total = cost_total + 1', 'cng.check_replay_differs'],
    'cost of a return' => ['update part_return_items set cost = cost + 1', 'cng.check_replay_differs'],
    'value of a count' => ['update part_adjustments set value_change = value_change - 1', 'cng.check_replay_differs'],
    'unpaid bills' => ['update expense_payments set amount = amount - 1', 'expenses.check_unpaid_differs'],
    'advance' => ['update staff_advances set amount = amount + 1', 'expenses.check_advance_differs'],
]);

it('names the member of staff whose advance differs, right after a correction too', function () {
    DB::statement('update staff_advances set amount = amount + 1');
    $problem = collect(app(AccountsChecker::class)->run())->firstWhere('key', 'expenses.check_advance_differs');
    expect($problem['data'])->toBe(['name' => 'Jamal', 'books' => '৳2,000', 'wanted' => '৳2,001']);
});

it('shows the owner today\'s CNG and parts sales apart, and what is low', function () {
    sellCng(buyCng([cngRow()])->units->sole(), ['sale_price' => '8000', 'down_payment' => '8000']);
    $plenty = Part::factory()->create(['name' => 'Oil filter', 'min_stock' => '1']);
    buyParts([partRow($plenty, '10', '100')]);
    Livewire::test(Home::class)->assertSeeInOrder([__('home.sales'), '৳8,000', __('home.part_sales'), '৳2,600'])->assertSee(__('home.low_stock'))->assertDontSee('Oil filter')->assertSee('Mobil Super');
    buyParts([partRow($this->mobil, '10', '5000')]);
    Livewire::test(Home::class)->assertDontSee(__('home.low_stock'))->assertDontSeeHtml('id="todo-low"');
});

it('shows a salesman no sales total', function () {
    $this->actingAs(User::factory()->create());
    Livewire::test(Home::class)->assertDontSee(__('home.low_stock'))->assertDontSee('৳2,600');
});
