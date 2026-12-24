<?php

use App\Livewire\Cng\EditContractEventPage;
use App\Livewire\Cng\EditContractPage;
use App\Models\Contract;
use App\Models\ContractAdjustment;
use App\Models\ContractReschedule;
use App\Models\ContractReturn;
use App\Models\CustomerPayment;
use App\Models\User;
use App\Services\AccountsChecker;
use Livewire\Livewire;

beforeEach(fn () => prepareContractSteps($this));

afterEach(fn () => expect(app(AccountsChecker::class)->run())->toBe([]));

it('corrects a sale on its page, showing baki and profit first', function () {
    $contract = enterSteps(['sale' => $this->steps['sale'], 'payment' => $this->steps['payment']])['sale'];
    $page = Livewire::test(EditContractPage::class, ['contract' => $contract])->assertSet('form.sale_price', '500000.00')->assertSee('R-00001')
        ->set('form.sale_price', '520000')->set('form.reason', 'ভুল দাম')->call('previewChange')->assertHasNoErrors();
    expect(array_column($page->get('preview')['balances'], 'after'))->toContain('322500.00')->and($page->get('preview')['profits'])->not->toBe([]);
    $page->confirmPreviewNow()->assertHasNoErrors();
    expect($contract->fresh()->sale_price)->toBe('520000.00');
});

it('lists the payments that go with a deleted sale', function () {
    $contract = enterSteps(['sale' => $this->steps['sale'], 'payment' => $this->steps['payment']])['sale'];
    Livewire::test(EditContractPage::class, ['contract' => $contract])->set('form.reason', 'ভুল')->call('previewDelete')
        ->assertSeeHtmlInOrder([__('money.preview_delete'), 'R-00001', '৳27,500'])->assertSee(__('cng.use_return'))->confirmPreviewNow()->assertHasNoErrors();
    expect(Contract::query()->standing()->count())->toBe(0)->and(CustomerPayment::query()->standing()->count())->toBe(0);
});

it('corrects each kind of entry on its page', function (string $end, string $step, string $field, string $value) {
    $saved = enterSteps([...$this->steps, $end === 'settle' ? 'return' : 'settle' => null]);
    Livewire::test(EditContractEventPage::class, ['type' => $saved[$step]->getMorphClass(), 'id' => $saved[$step]->id])->assertOk()
        ->set("form.{$field}", $value)->set('form.reason', 'ভুল')->call('previewChange')->assertHasNoErrors()->confirmPreviewNow()->assertHasNoErrors();
    expect($saved[$step]->fresh()->logValues()[$field])->toContain($value);
})->with([
    ['settle', 'payment', 'amount', '25000'], ['settle', 'waiver', 'amount', '4000'], ['settle', 'fee', 'amount', '600'],
    ['settle', 'dates', 'months', '8'], ['settle', 'settle', 'received', '190000'], ['return', 'return', 'agreed_value', '310000'],
]);

it('sends the payment of a settlement to the settlement', function () {
    $saved = enterSteps([...$this->steps, 'return' => null]);
    $payment = CustomerPayment::whereNotNull('settlement_id')->sole();
    $this->get(route('cng.events.edit', ['customer_payment', $payment->id]))->assertRedirect(route('cng.events.edit', ['contract_adjustment', $saved['settle']->id]));
    $this->get(route('cng.events.edit', ['user', 1]))->assertNotFound();
});

it('is only for the owner', function () {
    $saved = enterSteps([...$this->steps, 'settle' => null]);
    $this->actingAs(User::factory()->create());
    $this->get(route('cng.contracts.edit', $saved['sale']))->assertForbidden();

    foreach ([CustomerPayment::class, ContractAdjustment::class, ContractReschedule::class, ContractReturn::class] as $class) {
        $event = $class::query()->firstOrFail();
        $this->get(route('cng.events.edit', [$event->getMorphClass(), $event->id]))->assertForbidden();
    }
});
