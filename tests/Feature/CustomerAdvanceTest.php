<?php

use App\Actions\Customers\CorrectCustomerAdvance;
use App\Actions\Customers\RecordCustomerAdvance;
use App\Actions\Parts\CorrectPartSale;
use App\Enums\AccountCode;
use App\Livewire\Parts\EditPartSalePage;
use App\Livewire\Parts\SalePage;
use App\Livewire\Parts\SellPage;
use App\Livewire\People\CustomerAdvancePage;
use App\Livewire\People\CustomerPage;
use App\Livewire\People\EditCustomerAdvancePage;
use App\Models\Customer;
use App\Models\CustomerAdvance;
use App\Models\MoneyAccount;
use App\Models\Part;
use App\Models\PartSale;
use App\Models\User;
use App\Services\AccountsChecker;
use App\Services\LedgerService;
use App\Services\PartSaleCalculator;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;

beforeEach(function () {
    $this->travelTo('2026-12-20 12:00');
    $this->actingAs($this->owner = User::factory()->owner()->create());
    recordMoney('owner_in', '100000', ['date' => '2026-12-01']);
    $this->part = Part::factory()->create(['sale_price' => '800']);
    buyParts([partRow($this->part, '10', '5000')], ['date' => '2026-12-05']);
    $this->customer = Customer::factory()->create();
    $this->form = fn (string $type, string $amount): array => [
        'customer_id' => (string) $this->customer->id, 'type' => $type, 'amount' => $amount, 'date' => '2026-12-20', 'note' => '',
        'lines' => [['money_account_id' => (string) MoneyAccount::query()->orderBy('id')->value('id'), 'amount' => '']],
    ];
    $this->advance = fn (string $type, string $amount): CustomerAdvance => app(RecordCustomerAdvance::class)->handle((string) Str::uuid(), ($this->form)($type, $amount), true);
    // One at 800.
    $this->sale = fn (array $data): array => partSaleForm([saleRow($this->part, '1', '800')], ['customer_id' => (string) $this->customer->id, ...$data]);
    $this->sell = fn (array $data): PartSale => sellParts([saleRow($this->part, '1', '800')], ($this->sale)($data));
    $this->held = fn (?Customer $customer = null): string => app(LedgerService::class)->customerAdvance($customer ?? $this->customer);
    $this->problems = fn (): array => app(AccountsChecker::class)->run();
});

it('keeps extra money as a debt of the shop and leaves the due alone', function () {
    $sale = ($this->sell)(['paid_now' => '800', 'advance_kept' => '200']);

    expect(($this->held)())->toBe('200.00')
        ->and(balanceOf(AccountCode::CustomerAdvance))->toBe('200.00')
        ->and(balanceOf(AccountCode::CustomerBaki))->toBe('0.00')
        ->and(MoneyAccount::sole()->balance())->toBe('101000.00')
        ->and($sale->paymentLines->sole()->amount)->toBe('1000.00')
        ->and(($this->problems)())->toBe([]);
});

it('uses an advance on a bill', function () {
    ($this->advance)('received', '500');
    $sale = ($this->sell)(['advance_used' => '500', 'paid_now' => '100']);

    expect(($this->held)())->toBe('0.00')
        ->and(balanceOf(AccountCode::CustomerBaki))->toBe('200.00')
        ->and(app(PartSaleCalculator::class)->sums([$sale->id])[$sale->id])->toMatchArray(['due' => '200.00', 'paid' => '600.00'])
        ->and(($this->problems)())->toBe([]);
});

it('refuses a wrong use of an advance', function (Closure $data, string $field) {
    ($this->advance)('received', '500');

    try {
        ($this->sell)($data->call($this));
        $this->fail('It was saved.');
    } catch (ValidationException $exception) {
        expect($exception->errors())->toHaveKey($field)->and(PartSale::count())->toBe(0)->and(($this->held)())->toBe('500.00');
    }
})->with([
    'more than there is' => [fn () => ['advance_used' => '501'], 'advance_used'],
    'more than is left to pay' => [fn () => ['advance_used' => '500', 'paid_now' => '400'], 'paid_now'],
    'not a number' => [fn () => ['advance_used' => 'x'], 'advance_used'],
    'of nobody' => [fn () => ['advance_used' => '100', 'paid_now' => '700', 'customer_id' => ''], 'advance_used'],
    'of somebody else' => [fn () => ['advance_used' => '100', 'customer_id' => (string) Customer::factory()->create()->id], 'advance_used'],
    'keeping while using' => [fn () => ['advance_used' => '100', 'paid_now' => '700', 'advance_kept' => '50'], 'advance_kept'],
    'keeping while something is due' => [fn () => ['paid_now' => '700', 'advance_kept' => '50'], 'advance_kept'],
    'keeping for nobody' => [fn () => ['paid_now' => '800', 'advance_kept' => '50', 'customer_id' => ''], 'advance_kept'],
]);

it('gives an advance back, but not more than there is', function () {
    ($this->advance)('received', '500');
    ($this->advance)('returned', '200');

    expect(($this->held)())->toBe('300.00')
        ->and(MoneyAccount::sole()->balance())->toBe('100300.00')
        ->and(fn () => ($this->advance)('returned', '301'))->toThrow(ValidationException::class)
        ->and(($this->problems)())->toBe([]);
});

it('lets a salesman receive an advance and only the owner give it back', function () {
    $this->actingAs(User::factory()->create());
    ($this->advance)('received', '500');

    expect(($this->held)())->toBe('500.00')->and(fn () => ($this->advance)('returned', '100'))->toThrow(AuthorizationException::class);
    Livewire::test(CustomerPage::class, ['customer' => $this->customer])->assertSee(__('people.receive_advance'))->assertDontSee(__('people.return_advance'));
    $this->get(route('people.customers.advance', [$this->customer, 'type' => 'returned']))->assertForbidden();
});

it('does not delete a sale whose kept advance was spent until that is corrected', function () {
    $kept = ($this->sell)(['paid_now' => '800', 'advance_kept' => '200']);
    $using = ($this->sell)(['advance_used' => '200', 'paid_now' => '600']);

    expect(fn () => correctDocument(CorrectPartSale::class, $kept, null))->toThrow(ValidationException::class)
        ->and($kept->fresh()->isCancelled())->toBeFalse();

    correctDocument(CorrectPartSale::class, $using, ($this->sale)(['paid_now' => '800']));
    correctDocument(CorrectPartSale::class, $kept->fresh(), null);
    expect(($this->held)())->toBe('0.00')->and(($this->problems)())->toBe([]);
});

it('gives the advance back when the sale that used it is deleted or changed', function () {
    ($this->advance)('received', '500');
    $sale = ($this->sell)(['advance_used' => '500', 'paid_now' => '300']);
    correctDocument(CorrectPartSale::class, $sale, ($this->sale)(['advance_used' => '400', 'paid_now' => '400']));
    expect(($this->held)())->toBe('100.00');

    correctDocument(CorrectPartSale::class, $sale->fresh(), null);
    expect(($this->held)())->toBe('500.00')->and(($this->problems)())->toBe([]);
});

it('does not move a sale that kept a spent advance to another customer', function () {
    $kept = ($this->sell)(['paid_now' => '800', 'advance_kept' => '200']);
    ($this->advance)('returned', '200');
    $form = ($this->sale)(['paid_now' => '800', 'advance_kept' => '200', 'customer_id' => (string) Customer::factory()->create()->id]);

    expect(fn () => correctDocument(CorrectPartSale::class, $kept, $form))->toThrow(ValidationException::class);
});

it('corrects and deletes an advance, unless it was spent', function () {
    $advance = ($this->advance)('received', '500');
    correctDocument(CorrectCustomerAdvance::class, $advance, ($this->form)('received', '600'));
    expect(($this->held)())->toBe('600.00');

    ($this->sell)(['advance_used' => '100', 'paid_now' => '700']);
    expect(fn () => correctDocument(CorrectCustomerAdvance::class, $advance->fresh(), null))->toThrow(ValidationException::class)
        ->and(fn () => correctDocument(CorrectCustomerAdvance::class, $advance->fresh(), ($this->form)('received', '99')))->toThrow(ValidationException::class);

    correctDocument(CorrectCustomerAdvance::class, $advance->fresh(), ($this->form)('received', '100'));
    expect(($this->held)())->toBe('0.00')->and(($this->problems)())->toBe([]);
});

it('notices an advance that differs from the books', function () {
    $advance = ($this->advance)('received', '500');
    DB::table('customer_advances')->where('id', $advance->id)->update(['amount' => '400']);

    expect(array_column(($this->problems)(), 'key'))->toContain('people.check_customer_advance_differs');
});

it('keeps the change as an advance on the sales page', function () {
    $page = Livewire::test(SellPage::class)->call('addPart', $this->part->id)->set('form.paid_now', '1000')
        ->assertSee(__('parts.give_back_change'))->assertDontSee(__('parts.keep_as_advance'))
        ->call('chooseCustomer', $this->customer->id)->assertSee(__('parts.keep_as_advance'))
        ->set('form.keep_change', true)->assertDontSee(__('parts.give_back_change'))
        ->call('save')->assertHasNoErrors();

    expect(collect($page->get('confirmReview')['sums'])->pluck('value', 'label'))->toHaveKey(__('parts.kept_as_advance'), '৳200')->not->toHaveKey(__('parts.give_back_change'));
    $page->confirmNow()->assertHasNoErrors();
    $sale = PartSale::sole();

    expect($sale)->paid_now->toBe('800.00')->advance_kept->toBe('200.00');
    Livewire::test(SalePage::class, ['partSale' => $sale])->assertSee(__('parts.kept_as_advance'))->assertSee('৳200');
    $this->get(route('print.part-sales', $sale))->assertSee(__('parts.kept_as_advance'));
    Livewire::test(EditPartSalePage::class, ['partSale' => $sale])->assertSet('form.advance_kept', '200.00');
});

it('uses the advance of the chosen customer on the sales page', function () {
    ($this->advance)('received', '500');
    $page = Livewire::test(SellPage::class)->call('addPart', $this->part->id)->assertDontSee(__('parts.use_advance'))
        ->call('chooseCustomer', $this->customer->id)->assertSee(__('parts.use_advance'))
        ->call('useAdvance')->assertSet('form.advance_used', '500.00')
        ->call('payAll')->assertSet('form.paid_now', '300.00')
        ->call('save')->assertHasNoErrors();

    expect(collect($page->get('confirmReview')['sums'])->pluck('value', 'label'))->toHaveKey(__('parts.from_advance'), '−৳500');
    $page->confirmNow()->assertHasNoErrors();

    expect(PartSale::sole())->advance_used->toBe('500.00')->paid_now->toBe('300.00')
        ->and(($this->held)())->toBe('0.00');
    Livewire::test(SalePage::class, ['partSale' => PartSale::sole()])->assertSee(__('parts.from_advance'))->assertSee('৳300');
});

it('takes off no more advance than the bill, and forgets it with the customer', function () {
    ($this->advance)('received', '5000');
    Livewire::test(SellPage::class)->call('addPart', $this->part->id)->call('chooseCustomer', $this->customer->id)
        ->call('useAdvance')->assertSet('form.advance_used', '800.00')
        ->call('changeCustomer')->assertSet('form.advance_used', '')->assertSet('form.keep_change', false);
});

it('keeps an extra split payment as an advance', function () {
    addMoneyAccount();
    $page = Livewire::test(SellPage::class)->call('addPart', $this->part->id)->call('chooseCustomer', $this->customer->id)
        ->set('form.paid_now', '600')->call('splitPayment')->set('form.lines.1.amount', '300')
        ->set('form.keep_change', true)->call('save')->assertHasNoErrors()->confirmNow()->assertHasNoErrors();

    expect(PartSale::sole())->paid_now->toBe('800.00')->advance_kept->toBe('100.00')
        ->and(PartSale::sole()->paymentLines->pluck('amount')->all())->toBe(['600.00', '300.00'])
        ->and(($this->problems)())->toBe([]);
});

it('receives and gives back an advance from the page of the customer', function () {
    $page = fn (string $type, string $amount) => Livewire::withQueryParams(['type' => $type])->test(CustomerAdvancePage::class, ['customer' => $this->customer])
        ->set('form.amount', $amount)->call('save')->assertHasNoErrors();

    $page('received', '500')->assertSet('confirmReview.sums.0.value', '৳500')->confirmNow()->assertRedirect(route('people.customers.show', $this->customer));
    $page('returned', '200')->confirmNow()->assertHasNoErrors();
    expect(($this->held)())->toBe('300.00');

    Livewire::test(CustomerPage::class, ['customer' => $this->customer])->assertSee(__('people.advance_held'))->assertSee('৳300')->assertSee(__('people.advance_history'));
    Livewire::test(EditCustomerAdvancePage::class, ['customerAdvance' => CustomerAdvance::query()->oldest('id')->first()])->assertSet('form.amount', '500.00');
});
