<?php

use App\Actions\Lists\DeleteListItem;
use App\Actions\Lists\ToggleListItem;
use App\Actions\Parts\CorrectPartSale;
use App\Enums\AccountCode;
use App\Enums\ListType;
use App\Livewire\Parts\EditPartSalePage;
use App\Livewire\Parts\SalePage;
use App\Livewire\Parts\SellPage;
use App\Models\ChargeType;
use App\Models\Customer;
use App\Models\Part;
use App\Models\PartSale;
use App\Models\User;
use App\Services\AccountsChecker;
use App\Services\PartSaleCalculator;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;

beforeEach(function () {
    $this->travelTo('2026-12-20 12:00');
    $this->actingAs(User::factory()->owner()->create());
    recordMoney('owner_in', '100000', ['date' => '2026-12-01']);
    $this->part = Part::factory()->create(['sale_price' => '800']);
    buyParts([partRow($this->part, '10', '5000')], ['date' => '2026-12-05']);
    $this->customer = Customer::factory()->create();
    [$this->labour, $this->carrying] = ChargeType::query()->orderBy('id')->get()->all();
    $this->charge = fn (ChargeType $type, string $amount): array => ['charge_type_id' => (string) $type->id, 'amount' => $amount];
    // 2 at 800 less 10% = 1440, and 150 + 50 on top.
    $this->form = fn (array $data = []): array => partSaleForm([saleRow($this->part, '2', '800')], [
        'customer_id' => (string) $this->customer->id, 'discount_type' => 'percent', 'discount_value' => '10',
        'charges' => [($this->charge)($this->labour, '150'), ($this->charge)($this->carrying, '50')], 'paid_now' => '1000', ...$data,
    ]);
    $this->sell = fn (array $data = []): PartSale => sellParts([saleRow($this->part, '2', '800')], ($this->form)($data));
});

it('adds charges after the discount and posts them to their own income account', function () {
    $sale = ($this->sell)();

    expect($sale)->total->toBe('1640.00')->discount_amount->toBe('160.00')
        ->and(balanceOf(AccountCode::ExtraCharges))->toBe('200.00')
        ->and(balanceOf(AccountCode::PartsSales))->toBe('1600.00')
        ->and(ltrim(balanceOf(AccountCode::DiscountGiven), '-'))->toBe('160.00')
        ->and(balanceOf(AccountCode::CustomerBaki))->toBe('640.00')
        ->and(app(AccountsChecker::class)->run())->toBe([]);
});

it('does not give a charge back with the goods', function () {
    $sale = ($this->sell)();
    returnParts($sale, [returnRow($this->part, '2', '1440')]);

    // 1640 less 1000 paid less 1440 returned is 800 too much, which goes back.
    expect(balanceOf(AccountCode::ExtraCharges))->toBe('200.00')
        ->and(app(PartSaleCalculator::class)->sums([$sale->id])[$sale->id])->toMatchArray(['due' => '0.00', 'refunded' => '800.00'])
        ->and(app(AccountsChecker::class)->run())->toBe([]);
});

it('follows a correction and a deletion', function () {
    $sale = ($this->sell)();
    correctDocument(CorrectPartSale::class, $sale, ($this->form)(['charges' => [($this->charge)($this->labour, '100')]]));
    expect($sale->fresh()->total)->toBe('1540.00')->and(balanceOf(AccountCode::ExtraCharges))->toBe('100.00')->and(app(AccountsChecker::class)->run())->toBe([]);

    correctDocument(CorrectPartSale::class, $sale->fresh(), null);
    expect(balanceOf(AccountCode::ExtraCharges))->toBe('0.00')->and(app(AccountsChecker::class)->run())->toBe([]);
});

it('refuses a wrong charge', function (Closure $charges, string $field) {
    try {
        ($this->sell)(['charges' => $charges->call($this)]);
        $this->fail('It was saved.');
    } catch (ValidationException $exception) {
        expect($exception->errors())->toHaveKey($field)->and(PartSale::count())->toBe(0);
    }
})->with([
    'no amount' => [fn () => [($this->charge)($this->labour, '')], 'charges.0.amount'],
    'below zero' => [fn () => [($this->charge)($this->labour, '-5')], 'charges.0.amount'],
    'the same twice' => [fn () => [($this->charge)($this->labour, '5'), ($this->charge)($this->labour, '6')], 'charges.1.amount'],
    'an unknown one' => [fn () => [['charge_type_id' => '999', 'amount' => '5']], 'charges.0.amount'],
]);

it('keeps a used charge in the list, and a switched off one only on its old bills', function () {
    $sale = ($this->sell)();
    expect(fn () => app(DeleteListItem::class)->handle(ListType::ChargeTypes, $this->labour->id))->toThrow(ValidationException::class);

    app(ToggleListItem::class)->handle(ListType::ChargeTypes, $this->labour->id, false);
    expect(fn () => ($this->sell)())->toThrow(ValidationException::class);
    correctDocument(CorrectPartSale::class, $sale, ($this->form)(['note' => 'x']));
    expect($sale->fresh()->total)->toBe('1640.00');
});

it('can be added on the sales page and is shown in the review, the bill and its print', function () {
    Livewire::test(SellPage::class)->call('addPart', $this->part->id)
        ->call('addCharge', $this->labour->id)->call('addCharge', $this->labour->id)->call('addCharge', $this->carrying->id)
        ->assertCount('form.charges', 2)->call('removeCharge', 1)->assertCount('form.charges', 1)
        ->set('form.charges.0.amount', '150')->assertSee('৳950')
        ->set('form.paid_now', '950')->call('save')->assertHasNoErrors()
        ->assertSet('confirmReview.sums.0.label', __('parts.subtotal'))->assertSet('confirmReview.sums.1', ['label' => $this->labour->name, 'value' => '৳150', 'tone' => ''])->assertSet('confirmReview.sums.2.value', '৳950')
        ->confirmNow()->assertHasNoErrors();
    $sale = PartSale::sole();

    expect($sale->total)->toBe('950.00');
    Livewire::test(SalePage::class, ['partSale' => $sale])->assertSee($this->labour->name)->assertSee('৳150');
    $this->get(route('print.part-sales', $sale))->assertOk()->assertSee($this->labour->name)->assertSee('৳150');
    Livewire::test(EditPartSalePage::class, ['partSale' => $sale])->assertSet('form.charges.0.amount', '150.00');
});

it('keeps charges in a cart that is put aside', function () {
    Livewire::test(SellPage::class)->call('loadCart', ($this->form)())->assertSet('form.charges.1.amount', '50');
});
