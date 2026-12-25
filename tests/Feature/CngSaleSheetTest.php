<?php

use App\Livewire\Cng\SellPage;
use App\Models\CngUnit;
use App\Models\Contract;
use App\Models\Supplier;
use App\Models\User;
use Carbon\CarbonImmutable;
use Livewire\Livewire;

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-20 11:00', 'Asia/Dhaka'));
    $this->owner = User::factory()->owner()->create();
    $this->actingAs($this->owner);
    recordMoney('owner_in', '1000000', ['date' => '2026-12-01']);
    $this->unit = buyCng([cngRow(['price' => '440000'])], ['paid_now' => '300000'])->units->sole();
});

it('asks for a CNG first, and shows another one as soon as it is chosen', function () {
    $other = buyCng([cngRow(['price' => '210000'])])->units->sole();

    Livewire::test(SellPage::class)->assertSee(__('cng.choose_to_see'))->assertDontSee('৳4,40,000')
        ->call('chooseUnit', $this->unit->id)->assertDontSee(__('cng.choose_to_see'))->assertSee('৳4,40,000')->assertSee($this->unit->purchase->purchase_no)
        ->call('changeUnit')->call('chooseUnit', $other->id)->assertSee('৳2,10,000')->assertDontSee('৳4,40,000');
});

it('shows the owner every cost, and the profit from the actual cost', function () {
    addUnitCost($this->unit->id, ['type' => 'carrying', 'name' => '', 'amount' => '3000', 'date' => '2026-12-20', 'note' => '', 'lines' => saleForm($this->unit)['lines']]);
    addUnitCost($this->unit->id, ['type' => 'other', 'name' => 'Registration', 'amount' => '12000', 'date' => '2026-12-20', 'note' => '', 'lines' => saleForm($this->unit)['lines']]);

    Livewire::test(SellPage::class)->call('chooseUnit', $this->unit->id)
        ->assertSee('Registration')->assertSee('৳15,000')->assertSee('৳4,55,000')->assertSee(__('cng.type_price_for_profit'))->assertDontSee(__('cng.no_extra_costs'))
        ->set('form.sale_price', '500000')->assertViewHas('costs', fn (array $costs): bool => $costs['profit'] === '45000.00' && $costs['extra_total'] === '15000.00')
        ->set('form.discount_type', 'flat')->set('form.discount_value', '50000')->assertViewHas('costs', fn (array $costs): bool => $costs['profit'] === '-5000.00')->assertSee(__('cng.loss'))
        ->set('form.discount_value', 'abc')->assertViewHas('costs', fn (array $costs): bool => $costs['profit'] === null);
});

it('warns that the profit may be too high while no additional cost is recorded', function () {
    Livewire::test(SellPage::class)->call('chooseUnit', $this->unit->id)->assertSee(__('cng.no_extra_costs'));
});

it('shows what was paid when buying apart from what is owed to the supplier now', function () {
    $this->unit->purchase->supplier->update(['name' => 'Rahim Motors', 'phone' => '01711000009']);

    Livewire::test(SellPage::class)->call('chooseUnit', $this->unit->id)->assertSee('Rahim Motors')->assertSee('01711000009')
        ->assertViewHas('costs', fn (array $costs): bool => $costs['paid'] === '300000.00' && $costs['supplier_balance'] === '140000.00');
});

it('shows no cost, supplier or profit to a salesman', function () {
    Supplier::query()->update(['name' => 'Secret Motors']);
    $this->actingAs(User::factory()->create());

    Livewire::test(SellPage::class)->assertDontSee(__('cng.buy_new'))->set('form', saleForm($this->unit))->assertSee($this->unit->chassis_no)->assertSee('৳5,00,000')
        ->assertViewHas('costs', null)->assertDontSee('Secret Motors')->assertDontSee('4,40,000')->assertDontSee(__('cng.total_actual_cost'));
});

it('says at once that a sold CNG cannot be sold again, and shows no profit for it', function () {
    sellCng($this->unit);

    Livewire::withQueryParams(['unit' => (string) $this->unit->id])->test(SellPage::class)->assertSee(__('cng.already_sold'))
        ->set('form', saleForm(CngUnit::find($this->unit->id)))->assertViewHas('costs', fn (array $costs): bool => $costs['profit'] === null)
        ->call('save')->assertHasErrors('form.cng_unit_id');
    expect(Contract::count())->toBe(1);
});
