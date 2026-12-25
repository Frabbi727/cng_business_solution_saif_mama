<?php

use App\Actions\Cng\CorrectUnitCost;
use App\Actions\Cng\ReturnCng;
use App\Livewire\Cng\BuyPage;
use App\Livewire\Cng\EditPurchasePage;
use App\Livewire\Cng\EditUnitCostPage;
use App\Livewire\Cng\UnitCostPage;
use App\Livewire\Cng\UnitPage;
use App\Models\ActivityLog;
use App\Models\CngUnit;
use App\Models\CngUnitCost;
use App\Models\Purchase;
use App\Models\Supplier;
use App\Models\User;
use App\Services\AccountsChecker;
use App\Support\Money;
use Carbon\CarbonImmutable;
use Livewire\Livewire;

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-20 11:00', 'Asia/Dhaka'));
    $this->actingAs(User::factory()->owner()->create());
    recordMoney('owner_in', '1000000', ['date' => '2026-12-01']);
    $this->supplier = Supplier::factory()->create(['name' => 'Rahim Motors']);
    $this->filled = fn (array $row = [], array $data = []) => Livewire::test(BuyPage::class)
        ->set('form', purchaseForm([['id' => '', ...cngRow(['price' => '300000', ...$row])]], ['supplier_id' => (string) $this->supplier->id, 'invoice_no' => 'A-102', 'note' => 'n', 'paid_now' => '200000', ...$data]));
    $this->addCost = fn (CngUnit $unit, array $data = []): CngUnitCost => addUnitCost($unit->id, ['type' => 'decoration', 'name' => 'Bumper', 'amount' => '500', 'date' => '2026-12-20', 'note' => '', 'lines' => cashLine(), ...$data]);
    // The lines of the cost list must add up to what the CNG cost.
    $this->expectAddsUp = function (CngUnit $unit): void {
        $groups = Livewire::test(UnitPage::class, ['cngUnit' => $unit])->viewData('costs')['groups'];
        expect(Money::sum(array_column($groups, 'total')))->toBe($unit->fresh()->total_cost);

        foreach ($groups as $group) {
            expect(Money::sum(array_column(array_filter($group['lines'], fn (array $line): bool => ! $line['deleted']), 'amount')))->toBe($group['total']);
        }
    };
});

afterEach(fn () => expect(app(AccountsChecker::class)->run())->toBe([]));

it('asks only for the price of the company while buying', function () {
    $page = ($this->filled)();

    $page->assertSee(__('cng.costs_come_later'))->assertDontSeeHtml('form.units.0.carrying')->assertDontSeeHtml('form.units.0.decoration')
        ->assertDontSeeHtml('form.extra_lines.0')->assertDontSee(__('cng.actual_cost'));
    expect(preg_replace('/\s+/', ' ', strip_tags($page->html())))->toContain(__('cng.will_owe').' ৳1,00,000');
});

it('shows carrying and decoration on a purchase only when it was saved with them', function () {
    Livewire::test(EditPurchasePage::class, ['purchase' => buyCng([cngRow()])])
        ->assertDontSeeHtml('form.units.0.carrying')->assertDontSeeHtml('form.units.0.decoration')->assertDontSeeHtml('form.extra_lines.0');

    Livewire::test(EditPurchasePage::class, ['purchase' => buyCng([cngRow(['carrying' => '3000'])])])
        ->assertSeeHtml('form.units.0.carrying')->assertSeeHtml('form.units.0.decoration')->assertSeeHtml('form.extra_lines.0')->assertSee(__('cng.actual_cost'))
        ->set('form.units.0.carrying', '')->assertSeeHtml('form.units.0.carrying')->assertDontSeeHtml('form.extra_lines.0');
});

it('says what is bought and what stays owed, then opens the CNG', function () {
    $page = ($this->filled)(['chassis_no' => 'CH-9'])->call('save')->assertHasNoErrors();
    expect($page->get('confirmMessage'))->toContain('Bajaj RE', 'CH-9', '৳3,00,000', '৳2,00,000', '৳1,00,000', 'Rahim Motors');

    $page->confirmNow()->assertHasNoErrors()->assertRedirect(route('cng.stock.show', CngUnit::sole()));
});

it('stays for the next CNG of the same supplier', function (bool $isBelowZero) {
    $row = cngRow();
    $page = ($this->filled)(['color_id' => '', 'price' => '2000000'], $isBelowZero ? ['paid_now' => '2000000'] : [])->call('saveAndAddAnother')->confirmNow();

    if ($isBelowZero) {
        expect(Purchase::count())->toBe(0);
        $page->confirmNow();
    }

    $page->assertHasNoErrors()->assertNoRedirect();
    $form = $page->get('form');
    expect(Purchase::count())->toBe(1)
        ->and($form)->toMatchArray(['supplier_id' => (string) $this->supplier->id, 'invoice_no' => 'A-102', 'date' => '2026-12-02', 'note' => '', 'paid_now' => ''])
        ->and($form['units'])->toHaveCount(1)
        ->and($form['units'][0])->toEqual(['id' => '', 'brand_id' => $row['brand_id'], 'model_id' => $row['model_id'], 'color_id' => '', 'chassis_no' => '', 'engine_no' => '', 'price' => '']);

    $page->set('form.units.0.chassis_no', 'N1')->set('form.units.0.engine_no', 'N2')->set('form.units.0.price', '1000')->call('saveAndAddAnother')->confirmNow()->assertHasNoErrors();
    expect(Purchase::count())->toBe(2);
})->with(['enough money' => false, 'below zero' => true]);

it('saves once when the answer is tapped twice', function () {
    $page = ($this->filled)()->call('saveAndAddAnother');
    $token = $page->get('confirmToken');
    $page->call('confirmed', $token)->call('confirmed', $token);

    expect(Purchase::count())->toBe(1);
});

it('keeps going when the form holds a row that is not a CNG', function () {
    $row = cngRow();
    Livewire::test(BuyPage::class)->set('form', purchaseForm(['x', $row], ['supplier_id' => (string) $this->supplier->id]))
        ->call('saveAndAddAnother')->confirmNow()->assertHasNoErrors()->assertSet('form.units.0.brand_id', $row['brand_id']);

    expect(Purchase::count())->toBe(1);
});

it('corrects an old purchase with a block for each CNG', function () {
    $purchase = oldPurchase([cngRow(['carrying' => '10']), cngRow(['decoration' => '20'])]);
    Livewire::test(EditPurchasePage::class, ['purchase' => $purchase])
        ->assertSet('form.units.0.carrying', '10.00')->assertSet('form.units.0.decoration', '')->assertSet('form.units.1.decoration', '20.00')
        ->assertSee(__('cng.cng_number', ['number' => 2]))
        ->set('form.units.1.decoration', '50')->set('form.reason', 'ভুল')->call('previewChange')->assertHasNoErrors()->confirmPreviewNow()->assertHasNoErrors();

    expect($purchase->units()->orderBy('id')->pluck('total_cost')->all())->toBe(['1010.00', '1050.00']);
    expect(collect(ActivityLog::query()->latest('id')->firstOrFail()->changes())->firstWhere('old', '৳20')['new'])->toBe('৳50');
});

it('adds decoration, carrying and another cost with one save, and opens the CNG again', function () {
    $unit = buyCng([cngRow()])->units->sole();
    $page = Livewire::test(UnitCostPage::class, ['cngUnit' => $unit])
        ->assertCount('form.costs', 1)->assertSet('form.costs.0.type', 'decoration')->assertDontSee(__('cng.remove_cost'))
        ->set('form.costs.0.amount', '5000')->call('addCost')->assertSet('form.costs.1.type', 'carrying')->set('form.costs.1.amount', '3000')->assertSee('৳8,000')
        ->call('addCost')->assertSet('form.costs.2.type', 'other')->set('form.costs.2.name', 'Papers')->set('form.costs.2.amount', '200')->call('save')->assertHasNoErrors();
    expect($page->get('confirmMessage'))->toContain('৳5,000', '৳3,000', 'Papers', '৳200', '৳8,200');

    $token = $page->get('confirmToken');
    $page->call('confirmed', $token)->assertRedirect(route('cng.stock.show', $unit))->call('confirmed', $token);
    expect(CngUnitCost::count())->toBe(3)->and($unit->fresh()->total_cost)->toBe('9200.00');
    Livewire::test(EditUnitCostPage::class, ['cngUnitCost' => CngUnitCost::query()->orderBy('id')->firstOrFail()])->assertSet('form.type', 'decoration')->assertSet('form.name', '');
});

it('asks once when the costs together take an account below zero', function () {
    $unit = buyCng([cngRow()])->units->sole();
    $page = Livewire::test(UnitCostPage::class, ['cngUnit' => $unit])
        ->set('form.costs.0.amount', '600000')->call('addCost')->set('form.costs.1.amount', '600000')->call('save')->confirmNow();
    expect(CngUnitCost::count())->toBe(0);

    $page->confirmNow()->assertHasNoErrors();
    expect(CngUnitCost::count())->toBe(2);
});

it('says next to the box what is wrong with a cost', function () {
    Livewire::test(UnitCostPage::class, ['cngUnit' => buyCng([cngRow()])->units->sole()])
        ->call('save')->assertHasErrors('form.costs.0.amount')
        ->set('form.costs.0.type', 'other')->set('form.costs.0.amount', '500')->call('save')->assertHasErrors('form.costs.0.name');
});

it('takes a cost line away, but never the last one', function () {
    Livewire::test(UnitCostPage::class, ['cngUnit' => buyCng([cngRow()])->units->sole()])
        ->set('form.costs.0.amount', '100')->call('addCost')->set('form.costs.1.amount', '200')
        ->call('removeCost', 0)->assertCount('form.costs', 1)->assertSet('form.costs.0.amount', '200')->assertSet('form.costs.0.type', 'carrying')
        ->call('removeCost', 0)->assertCount('form.costs', 1);
});

it('groups what a CNG cost, and the groups add up', function () {
    $unit = buyCng([cngRow(['price' => '300000', 'carrying' => '3000', 'decoration' => '5000'])])->units->sole();
    ($this->addCost)($unit, ['amount' => '12000']);

    Livewire::test(UnitPage::class, ['cngUnit' => $unit])
        ->assertSeeInOrder(['৳3,00,000', __('enums.cng_unit_cost_type.carrying'), '৳3,000', __('enums.cng_unit_cost_type.decoration'), '৳17,000', __('cng.while_buying'), '৳5,000', 'Bumper', '৳12,000', __('cng.actual_cost'), '৳3,20,000'])
        ->assertDontSee(__('enums.cng_unit_cost_type.other'))->assertDontSee(__('cng.before_return'));
    ($this->expectAddsUp)($unit);
});

it('shows a deleted cost without counting it', function () {
    $unit = buyCng([cngRow()])->units->sole();
    ($this->addCost)($unit, ['amount' => '700']);
    correctDocument(CorrectUnitCost::class, ($this->addCost)($unit, ['name' => 'Mistake']), null);

    Livewire::test(UnitPage::class, ['cngUnit' => $unit])->assertSee('Mistake')->assertSeeHtml('line-through');
    ($this->expectAddsUp)($unit);
});

it('starts again from the agreed value after a return', function () {
    $unit = buyCng([cngRow(['price' => '300000', 'decoration' => '5000'])])->units->sole();
    ($this->addCost)($unit, ['name' => 'Before']);
    $sale = sellCng($unit->fresh());
    changeContract(ReturnCng::class, $sale, ['agreed_value' => '250000']);
    // The same day as the return, but after it.
    ($this->addCost)($unit, ['name' => 'After', 'amount' => '900']);

    Livewire::test(UnitPage::class, ['cngUnit' => $unit])
        ->assertSeeInOrder([__('cng.taken_back_for'), '৳2,50,000', 'After', __('cng.actual_cost'), '৳2,50,900', __('cng.before_return'), '৳3,00,000', 'Before']);
    ($this->expectAddsUp)($unit);

    $this->actingAs(User::factory()->create());
    Livewire::test(UnitPage::class, ['cngUnit' => $unit])->assertDontSee('250900')->assertDontSee('৳2,50,900')->assertDontSee(__('cng.actual_cost'))->assertViewHas('costs', null);
});
