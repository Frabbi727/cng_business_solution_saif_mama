<?php

use App\Actions\People\SaveSupplier;
use App\Livewire\People\SupplierPage;
use App\Livewire\People\SuppliersPage;
use App\Models\Supplier;
use App\Models\User;
use App\Services\LedgerService;
use Illuminate\Auth\Access\AuthorizationException;
use Livewire\Livewire;

beforeEach(fn () => $this->actingAs(User::factory()->owner()->create()));

it('adds and changes a supplier', function () {
    Livewire::test(SuppliersPage::class)->set('form', ['name' => 'Bajaj House', 'phone' => '', 'address' => ''])->call('save')->confirmNow()->assertHasNoErrors()->assertSee('Bajaj House');

    Livewire::test(SupplierPage::class, ['supplier' => Supplier::sole()])->call('edit')->set('form.phone', '01711000009')->call('save')->confirmNow()->assertSee('01711000009');
    expect(Supplier::sole()->phone)->toBe('01711000009');
});

it('needs a name and refuses a wrong phone', function () {
    Livewire::test(SuppliersPage::class)->set('form', ['name' => '', 'phone' => '12', 'address' => ''])->call('save')->assertHasErrors(['form.name', 'form.phone']);
});

it('shows dena and advance apart', function () {
    $owed = app(SaveSupplier::class)->handle(['name' => 'Owed']);
    $paid = app(SaveSupplier::class)->handle(['name' => 'Paid ahead']);
    postParty(supplierId: $owed->id, isCredit: true);
    postParty(supplierId: $paid->id);

    expect(app(LedgerService::class)->supplierBalance($owed))->toBe('700.00')->and(app(LedgerService::class)->supplierBalance($paid))->toBe('-700.00');
    Livewire::test(SuppliersPage::class)->assertSeeInOrder(['Owed', __('people.dena'), '৳700', 'Paid ahead', __('people.advance'), '৳700'])->assertDontSee('-৳700');
});

it('is closed to a salesman', function () {
    $supplier = app(SaveSupplier::class)->handle(['name' => 'Bajaj House']);
    $this->actingAs(User::factory()->create());

    $this->get(route('people.suppliers'))->assertForbidden();
    $this->get(route('people.suppliers.show', $supplier))->assertForbidden();
    expect(fn () => app(SaveSupplier::class)->handle(['name' => 'X']))->toThrow(AuthorizationException::class);
});
