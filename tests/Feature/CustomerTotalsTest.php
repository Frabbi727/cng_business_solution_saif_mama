<?php

use App\Actions\Parts\CorrectPartSale;
use App\Livewire\Parts\SellPage;
use App\Livewire\People\CustomerPage;
use App\Livewire\People\CustomersPage;
use App\Models\Customer;
use App\Models\Part;
use App\Models\PartSale;
use App\Models\User;
use App\Services\AccountsChecker;
use App\Support\Money;
use Livewire\Livewire;

beforeEach(function () {
    $this->travelTo('2026-12-20 12:00');
    $this->actingAs(User::factory()->owner()->create());
    recordMoney('owner_in', '100000', ['date' => '2026-12-01']);
    $this->part = Part::factory()->create(['sale_price' => '800']);
    buyParts([partRow($this->part, '10', '5000')], ['date' => '2026-12-05']);
    $this->customer = Customer::factory()->create();
    // One at 800.
    $this->sell = fn (array $data): PartSale => sellParts([saleRow($this->part, '1', '800')], partSaleForm([saleRow($this->part, '1', '800')], ['customer_id' => (string) $this->customer->id, ...$data]));
});

it('gives change for extra money, keeps nothing of it, and carries only the due to the next bill', function () {
    $row = function (string $bill, string $paid, string $due): void {
        Livewire::test(CustomersPage::class)->assertViewHas('totals', [$this->customer->id => ['bill' => $bill, 'paid' => $paid]])
            ->assertViewHas('balances', [$this->customer->id => $due]);
        expect(Money::sub($bill, $paid))->toBe($due)->and(app(AccountsChecker::class)->run())->toBe([]);
    };
    $buy = fn (string $price) => Livewire::test(SellPage::class)->call('addPart', $this->part->id)->set('form.items.0.unit_price', $price)->call('chooseCustomer', $this->customer->id);

    // A bill of 300 and a note of 1,000: 700 goes back, and only 300 comes in.
    $buy('300')->set('form.paid_now', '1000')->assertSee('৳700')->call('save')->confirmNow()->assertHasNoErrors();
    $row('300.00', '300.00', '0.00');

    // A bill of 1,000 with 300 given.
    $buy('1000')->set('form.paid_now', '300')->call('save')->confirmNow()->assertHasNoErrors();
    $row('1300.00', '600.00', '700.00');

    receivePartsBaki(PartSale::query()->latest('id')->first(), '700');
    $row('1300.00', '1300.00', '0.00');
});

it('counts returns, waivers and deleted bills in the totals of a customer', function () {
    $sale = ($this->sell)(['paid_now' => '500']);
    waiveParts($sale, '50');
    correctDocument(CorrectPartSale::class, ($this->sell)(['paid_now' => '800']), null);

    Livewire::test(CustomersPage::class)->assertViewHas('totals', [$this->customer->id => ['bill' => '750.00', 'paid' => '500.00']])
        ->assertViewHas('balances', [$this->customer->id => '250.00']);
});

it('counts the down payment and the instalments of a CNG in what a customer paid', function () {
    $contract = goldenSale();
    receiveKisti($contract, '1000');
    $down = $contract->down_payment;

    Livewire::test(CustomersPage::class)->assertViewHas('totals', function (array $totals) use ($contract, $down): bool {
        ['bill' => $bill, 'paid' => $paid] = $totals[$contract->customer_id];

        return $paid === Money::add($down, '1000') && $bill === Money::sum([$down, $contract->principal, $contract->interest_total]);
    });
});

it('shows what was paid on each bill of a customer', function () {
    ($this->sell)(['paid_now' => '300']);

    Livewire::test(CustomerPage::class, ['customer' => $this->customer])->assertSeeInOrder([__('people.total_bill'), '৳800', __('people.total_paid'), '৳300', __('people.total_baki'), '৳500'])
        ->assertSeeInOrder(['id="tab-bills"', __('parts.total'), __('people.paid'), __('people.baki')], false);
});
