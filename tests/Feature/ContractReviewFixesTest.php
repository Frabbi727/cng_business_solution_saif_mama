<?php

use App\Actions\Cng\AddUnitCost;
use App\Actions\Cng\ReturnCng;
use App\Actions\Cng\SettleContract;
use App\Models\ContractAdjustment;
use App\Models\User;
use App\Services\AccountsChecker;
use Illuminate\Support\Str;

beforeEach(fn () => prepareContractSteps($this));

afterEach(fn () => expect(app(AccountsChecker::class)->run())->toBe([]));

it('moves a sale to the CNG it was really about', function (string $costDate, string $unitCost) {
    $sale = enterSteps(['sale' => $this->steps['sale']])['sale'];
    app(AddUnitCost::class)->handle((string) Str::uuid(), $this->units[1]->id, ['type' => 'other', 'name' => 'Repair', 'amount' => '3000', 'date' => $costDate, 'lines' => cashLine()]);

    correctDocument(correctionOf('sale'), $sale, [...$this->steps['sale'], 'cng_unit_id' => (string) $this->units[1]->id]);
    expect($sale->fresh())->cng_unit_id->toBe($this->units[1]->id)->unit_cost->toBe($unitCost);
})->with([['2026-12-08', '403000.00'], ['2026-12-10', '403000.00']]);

it('moves a returned sale to a CNG that was sold and returned before', function () {
    $saved = enterSteps([...$this->steps, 'settle' => null]);
    $earlier = sellCng($this->units[1]->fresh(), [...$this->steps['sale'], 'cng_unit_id' => (string) $this->units[1]->id, 'date' => '2026-12-06', 'first_due_date' => '2027-01-06']);
    changeContract(ReturnCng::class, $earlier, ['date' => '2026-12-07', 'agreed_value' => '350000']);

    correctDocument(correctionOf('sale'), $saved['sale'], [...$this->steps['sale'], 'cng_unit_id' => (string) $this->units[1]->id]);
    expect($saved['sale']->fresh()->unit_cost)->toBe('350000.00')->and($this->units[1]->fresh()->total_cost)->toBe('300000.00')
        ->and($this->units[0]->fresh()->total_cost)->toBe('450000.00');
});

it('corrects what a settlement received after the CNG came back', function () {
    $sale = enterSteps(['sale' => $this->steps['sale']])['sale'];
    $settlement = changeContract(SettleContract::class, $sale, ['received' => '0', 'date' => '2026-12-12']);
    changeContract(ReturnCng::class, $sale, ['date' => '2026-12-14', 'agreed_value' => '300000']);

    foreach (['10000', '0', '20000'] as $received) {
        correctDocument(correctionOf('settle'), $settlement, ['date' => '2026-12-12', 'received' => $received, 'lines' => cashLine(), 'note' => 'k']);
        expect(ContractAdjustment::findOrFail($settlement->id)->amount)->toBe(bcsub('330000', $received, 2));
    }
});

it('hides the value of a returned CNG and the reasons of the owner from a salesman', function () {
    $saved = enterSteps(['sale' => $this->steps['sale'], 'return' => [...$this->steps['return'], 'agreed_value' => '287654', 'reason' => 'worth-secret']]);
    $page = fn () => $this->get(route('cng.contracts.show', $saved['sale']))->assertOk();
    $page()->assertSee('2,87,654')->assertSee('worth-secret');

    $this->actingAs(User::factory()->create());
    $page()->assertSee(__('enums.item_type.contract_return'))->assertDontSee('2,87,654')->assertDontSee('287654')->assertDontSee('worth-secret');
});

it('keeps the reason of a settlement off the receipt', function () {
    $contract = enterSteps(['sale' => $this->steps['sale']])['sale'];
    $settlement = changeContract(SettleContract::class, $contract, ['received' => '300000', 'reason' => 'private-reason']);
    $this->get(route('print.receipts', $settlement->settlementPayment()->operation_id))->assertOk()->assertDontSee('private-reason');

    $this->actingAs(User::factory()->create());
    $this->get(route('cng.contracts.show', $contract))->assertDontSee('private-reason');
});
