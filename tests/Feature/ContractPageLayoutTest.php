<?php

use App\Livewire\Cng\ContractPage;
use App\Models\User;
use App\Services\ContractCalculator;
use App\Support\Money;
use Livewire\Livewire;

beforeEach(fn () => prepareContractSteps($this));

it('shows the whole value, what was received and what is due so that they add up', function () {
    $contract = enterSteps([...$this->steps, 'settle' => null, 'return' => null])['sale']->fresh();
    $page = Livewire::test(ContractPage::class, ['contract' => $contract]);
    $position = app(ContractCalculator::class)->positions($contract->newCollection([$contract]))[$contract->id];

    expect($page->viewData('received'))->toBe(Money::sum([$contract->down_payment, '27500', '20000']))
        ->and(Money::sub($page->viewData('totalValue'), Money::add($page->viewData('received'), $position['waived'])))->toBe($position['due']);
    $page->assertSeeInOrder([__('cng.total_value'), Money::format($page->viewData('totalValue')), __('people.total_received'), Money::format($page->viewData('received')), __('people.baki'), Money::format($position['due'])]);
});

it('keeps payments apart from the other transactions, newest first, and leaves none out', function () {
    $saved = enterSteps([...$this->steps, 'settle' => null, 'return' => null]);
    $page = Livewire::test(ContractPage::class, ['contract' => $saved['sale']]);

    expect($page->viewData('payments')->modelKeys())->toBe([$saved['second']->id, $saved['payment']->id])
        ->and($page->viewData('events')->pluck('sequence')->all())->toBe($saved['sale']->events()->pluck('sequence')->reverse()->values()->all());
    $page->assertSeeInOrder(['id="panel-payments"', $saved['second']->receipt_no, $saved['payment']->receipt_no, __('cng.paid_at_sale'), __('people.total_received'),
        'id="panel-events"', $saved['second']->receipt_no, __('enums.item_type.contract_reschedule'), __('enums.adjustment_type.charge'), __('enums.adjustment_type.waiver'), $saved['payment']->receipt_no, $saved['sale']->entryTitle()], false);
});

it('shows cost, profit and the activity log to the owner only', function () {
    $contract = enterSteps(['sale' => $this->steps['sale']])['sale'];
    Livewire::test(ContractPage::class, ['contract' => $contract])->assertSee(__('cng.cost_and_profit'))->assertSee('panel-changes', false);

    $this->actingAs(User::factory()->create());
    Livewire::test(ContractPage::class, ['contract' => $contract])->assertDontSee(__('cng.cost_and_profit'))->assertDontSee(Money::format($contract->unit_cost))->assertDontSee('panel-changes', false)->assertSee('panel-payments', false);
});

it('opens for a contract that was returned', function () {
    $contract = enterSteps([...$this->steps, 'settle' => null])['sale'];
    Livewire::test(ContractPage::class, ['contract' => $contract])->assertSee(__('cng.due_ended'));
});
