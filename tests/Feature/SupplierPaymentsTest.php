<?php

use App\Actions\Cng\CorrectPurchase;
use App\Actions\Suppliers\CorrectSupplierPayment;
use App\Actions\Suppliers\PaySupplier;
use App\Exceptions\BelowZeroException;
use App\Livewire\Money\EditSupplierPaymentPage;
use App\Livewire\Money\PayPage;
use App\Livewire\People\SupplierPage;
use App\Models\MoneyAccount;
use App\Models\Supplier;
use App\Models\SupplierPayment;
use App\Models\User;
use App\Services\AccountsChecker;
use App\Services\LedgerService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;

beforeEach(function () {
    $this->actingAs(User::factory()->owner()->create());
    $this->cash = MoneyAccount::query()->orderBy('id')->firstOrFail();
    $this->supplier = Supplier::factory()->create(['name' => 'Bajaj House']);
    recordMoney('owner_in', '10000', ['date' => '2026-12-01']);
    $this->dena = fn (): string => app(LedgerService::class)->supplierBalance($this->supplier);
    $this->pay = fn (string $amount, array $data = [], bool $accept = true): SupplierPayment => app(PaySupplier::class)->handle((string) Str::uuid(), [
        'type' => 'paid', 'supplier_id' => $this->supplier->id, 'amount' => $amount, 'date' => '2026-12-05', 'note' => '', 'lines' => [['money_account_id' => $this->cash->id, 'amount' => '']], ...$data,
    ], $accept);
});

afterEach(fn () => expect(app(AccountsChecker::class)->run())->toBe([]));

it('pays a supplier in parts until nothing is owed', function () {
    buyCng([cngRow()], ['supplier_id' => $this->supplier->id]);
    ($this->pay)('400');
    expect(($this->dena)())->toBe('600.00');
    ($this->pay)('600');
    expect(($this->dena)())->toBe('0.00')->and($this->cash->balance())->toBe('9000.00');
});

it('uses an advance for the next purchase without another entry', function () {
    ($this->pay)('700');
    expect(($this->dena)())->toBe('-700.00');
    buyCng([cngRow()], ['supplier_id' => $this->supplier->id]);
    expect(($this->dena)())->toBe('300.00');
});

it('asks before more is paid than owed', function () {
    buyCng([cngRow()], ['supplier_id' => $this->supplier->id]);
    $page = Livewire::test(PayPage::class)->set('form.supplier_id', (string) $this->supplier->id)->set('form.amount', '1200')->call('save');
    expect($page->get('confirmReview')['warnings'])->toContain(__('people.stays_as_advance', ['amount' => '৳200']));
    $page->confirmNow()->assertHasNoErrors();
    expect(($this->dena)())->toBe('-200.00');
});

it('takes back an advance, but never more than the advance', function () {
    ($this->pay)('500');
    expect(fn () => ($this->pay)('501', ['type' => 'refunded']))->toThrow(ValidationException::class);
    ($this->pay)('500', ['type' => 'refunded']);
    expect(($this->dena)())->toBe('0.00')->and($this->cash->balance())->toBe('10000.00');
});

it('asks before an account goes below zero', function () {
    expect(fn () => ($this->pay)('10001', [], false))->toThrow(BelowZeroException::class);
    expect(SupplierPayment::count())->toBe(0);
});

it('leaves an advance when a purchase is corrected below what was paid', function () {
    $row = cngRow();
    $purchase = buyCng([$row], ['supplier_id' => $this->supplier->id, 'paid_now' => '1000']);
    correctDocument(CorrectPurchase::class, $purchase, purchaseForm([[...$row, 'id' => $purchase->units->sole()->id, 'price' => '800']], ['supplier_id' => $this->supplier->id, 'paid_now' => '1000']));
    expect(($this->dena)())->toBe('-200.00');
});

it('corrects and deletes a payment as if it was entered right', function () {
    $payment = ($this->pay)('400');
    Livewire::test(EditSupplierPaymentPage::class, ['supplierPayment' => $payment])->set('form.amount', '250')->set('form.reason', 'ভুল')
        ->call('previewChange')->confirmPreviewNow()->assertHasNoErrors();
    expect(($this->dena)())->toBe('-250.00')->and($this->cash->balance())->toBe('9750.00');

    correctDocument(CorrectSupplierPayment::class, $payment, null);
    expect(($this->dena)())->toBe('0.00')->and($this->cash->balance())->toBe('10000.00');
});

it('shows purchases and payments with the balance after each', function () {
    ($this->pay)('300', ['date' => '2026-12-01']);
    buyCng([cngRow()], ['supplier_id' => $this->supplier->id, 'date' => '2026-12-03', 'paid_now' => '100']);
    $deleted = ($this->pay)('55');
    correctDocument(CorrectSupplierPayment::class, $deleted, null);

    Livewire::test(SupplierPage::class, ['supplier' => $this->supplier])
        ->assertSeeInOrder(['03/12/2026', 'P-00001', '৳1,000', '৳100', '৳600', '01/12/2026', '৳300', __('people.advance'), '৳300'])->assertDontSee('৳55');
});

it('lets the owner pay a switched-off supplier who is still owed money', function () {
    buyCng([cngRow()], ['supplier_id' => $this->supplier->id]);
    $this->supplier->update(['is_active' => false]);
    Livewire::test(PayPage::class)->assertSee('Bajaj House');
    ($this->pay)('1000');
    expect(Livewire::test(PayPage::class)->viewData('suppliers'))->not->toHaveKey($this->supplier->id);
});

it('refuses wrong payments', function (array $data, string $field) {
    Livewire::test(PayPage::class)->set('form', ['type' => 'paid', 'supplier_id' => (string) $this->supplier->id, 'amount' => '5', 'date' => '2026-12-05', 'note' => '', 'lines' => [['money_account_id' => (string) $this->cash->id, 'amount' => '']], ...$data])
        ->call('save')->assertHasErrors("form.{$field}");
})->with([[['amount' => '0'], 'amount'], [['supplier_id' => ''], 'supplier_id'], [['type' => 'x'], 'type'], [['date' => '2099-01-01'], 'date'], [['lines' => []], 'lines']]);

it('is closed to a salesman', function () {
    $payment = ($this->pay)('5');
    $this->actingAs(User::factory()->create());
    $this->get(route('money.pay'))->assertForbidden();
    $this->get(route('money.supplier-payments.edit', $payment))->assertForbidden();
    expect(fn () => ($this->pay)('5'))->toThrow(AuthorizationException::class);
});
