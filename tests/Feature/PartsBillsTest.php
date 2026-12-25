<?php

use App\Actions\Parts\CorrectPartReturn;
use App\Actions\Parts\CorrectPartSale;
use App\Enums\LogAction;
use App\Livewire\Parts\SalePage;
use App\Models\ActivityLog;
use App\Models\Customer;
use App\Models\Part;
use App\Models\ShopSetting;
use App\Models\User;
use Carbon\CarbonImmutable;
use Livewire\Livewire;

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-20 11:00', 'Asia/Dhaka'));
    $this->actingAs($this->owner = User::factory()->owner()->create(['name' => 'Saif']));
    ShopSetting::current()->update(['name' => 'Mama CNG', 'phone' => '01712345678', 'bill_footer' => 'Thank you']);
    $this->mobil = Part::factory()->create(['name' => 'Mobil Super']);
    buyParts([partRow($this->mobil, '100', '51234')]);
    $this->customer = Customer::factory()->create(['name' => 'Karim Mia']);
    $this->sale = sellParts([saleRow($this->mobil, '10', '650', ['discount_type' => 'percent', 'discount_value' => '10'])], [
        'customer_id' => (string) $this->customer->id, 'discount_type' => 'flat', 'discount_value' => '50', 'paid_now' => '5000',
    ]);
});

it('prints a parts bill for a salesman, without its cost', function () {
    $this->actingAs(User::factory()->create());
    $this->get(route('print.part-sales', $this->sale))->assertOk()
        ->assertSee('Mama CNG')->assertSee('01712345678')->assertSee('Thank you')->assertSee($this->sale->sale_no)->assertSee('20/12/2026')->assertSee('Karim Mia')->assertSee('Mobil Super')
        ->assertSee('৳650')->assertSee('৳5,850')->assertSee('৳50')->assertSee('৳5,800')->assertSee('৳5,000')->assertSee('৳800')->assertSee('Saif')
        ->assertDontSee('5,123')->assertDontSee('512.34')->assertDontSee('5123');
    expect(ActivityLog::query()->where('action', LogAction::Printed)->where('subject_type', 'part_sale')->count())->toBe(1);
});

it('prints a return slip with what was given back', function () {
    $return = returnParts($this->sale, [returnRow($this->mobil, '2', '1160')]);
    $this->actingAs(User::factory()->create());
    $this->get(route('print.part-returns', $return))->assertOk()
        ->assertSee('Mama CNG')->assertSee($this->sale->sale_no)->assertSee('Karim Mia')->assertSee('Mobil Super')->assertSee('৳1,160')->assertSee('৳360')->assertSee('৳800')
        ->assertDontSee('1,024')->assertDontSee('1024');
});

it('prints a return without a bill', function () {
    $return = returnParts(null, [returnRow($this->mobil, '1', '600')]);
    $this->get(route('print.part-returns', $return))->assertOk()->assertSee('৳600')->assertSee(__('parts.walk_in'));
});

it('has a link to each on the page of the sale', function () {
    $return = returnParts($this->sale, [returnRow($this->mobil, '2', '1160')]);
    Livewire::test(SalePage::class, ['partSale' => $this->sale])->assertSee(route('print.part-sales', $this->sale))->assertSee(route('print.part-returns', $return));
});

it('does not print what was deleted', function () {
    $return = returnParts($this->sale, [returnRow($this->mobil, '2', '1160')]);
    correctDocument(CorrectPartReturn::class, $return, null);
    correctDocument(CorrectPartSale::class, $this->sale, null);
    $this->get(route('print.part-returns', $return))->assertNotFound();
    $this->get(route('print.part-sales', $this->sale))->assertNotFound();
});
