<?php

use App\Actions\People\DeletePerson;
use App\Actions\People\SaveCustomer;
use App\Actions\People\SetPersonActive;
use App\Enums\AccountCode;
use App\Enums\LogAction;
use App\Exceptions\SamePhoneException;
use App\Ledger\EntryLine;
use App\Livewire\People\CustomerFormPage;
use App\Livewire\People\CustomerPage;
use App\Livewire\People\CustomersPage;
use App\Models\Account;
use App\Models\ActivityLog;
use App\Models\Customer;
use App\Models\JournalLine;
use App\Models\User;
use App\Services\LedgerService;
use Illuminate\Auth\Access\AuthorizationException;
use Livewire\Livewire;

beforeEach(fn () => $this->actingAs(User::factory()->owner()->create()));

/** @param array<string, mixed> $change */
function customerForm(array $change = []): array
{
    return [...['name' => 'রহিম মিয়া', 'phone' => '01711000001', 'nid' => '1234567890', 'address' => 'Mirpur', 'guarantor_name' => '', 'guarantor_phone' => ''], ...$change];
}

it('keeps name, phone and NID in one clean form', function () {
    $customer = app(SaveCustomer::class)->handle(customerForm(['phone' => '+880 1711-000001', 'nid' => ' ১২৩৪ ৫৬৭-৮৯০ ']));

    expect($customer)->phone->toBe('01711000001')->nid->toBe('1234567890')->guarantor_name->toBeNull()
        ->and(ActivityLog::sole())->action->toBe(LogAction::Created)->subject_type->toBe('customer');
});

it('refuses missing or wrong details', function (array $change, string $field) {
    Livewire::test(CustomerFormPage::class)->set('form', customerForm($change))->call('save')->assertHasErrors("form.{$field}");
    expect(Customer::count())->toBe(0);
})->with([
    'no name' => [['name' => ' '], 'name'],
    'no phone' => [['phone' => ''], 'phone'],
    'wrong phone' => [['phone' => '0171'], 'phone'],
    'no nid' => [['nid' => ''], 'nid'],
    '9 digits' => [['nid' => '123456789'], 'nid'],
    '11 digits' => [['nid' => '12345678901'], 'nid'],
    '16 digits' => [['nid' => '1234567890123456'], 'nid'],
    'letters' => [['nid' => '12345678AB'], 'nid'],
    'a list' => [['nid' => ['1234567890']], 'nid'],
    'wrong guarantor phone' => [['guarantor_phone' => '12'], 'guarantor_phone'],
]);

it('accepts NIDs of 10, 13 and 17 digits', function (string $nid) {
    expect(app(SaveCustomer::class)->handle(customerForm(['nid' => $nid]))->nid)->toBe($nid);
})->with(['1234567890', '1234567890123', '12345678901234567']);

it('refuses an NID that is already there, and says whose it is', function () {
    app(SaveCustomer::class)->handle(customerForm());

    Livewire::test(CustomerFormPage::class)->set('form', customerForm(['name' => 'Karim', 'phone' => '01711000002']))->call('save')
        ->assertHasErrors('form.nid')->assertSee(__('people.nid_taken', ['name' => 'রহিম মিয়া']));
});

it('asks about a phone that is already there, then saves', function () {
    app(SaveCustomer::class)->handle(customerForm());
    $form = customerForm(['name' => 'Karim', 'nid' => '9999999999']);

    expect(fn () => app(SaveCustomer::class)->handle($form))->toThrow(SamePhoneException::class);

    Livewire::test(CustomerFormPage::class)->set('form', $form)->call('save')->assertSee(__('people.confirm_same_phone', ['names' => 'রহিম মিয়া']))->confirmNow();
    expect(Customer::where('phone', '01711000001')->count())->toBe(2);
});

it('finds customers by name, phone and NID', function (string $search) {
    app(SaveCustomer::class)->handle(customerForm());
    app(SaveCustomer::class)->handle(customerForm(['name' => 'Karim', 'phone' => '01811000002', 'nid' => '9999999999']));

    Livewire::test(CustomersPage::class)->set('search', $search)->assertSee('রহিম মিয়া')->assertDontSee('Karim');
})->with(['রহিম', '01711', '০১৭১১', '34567890']);

it('lets a salesman add a customer but not change one', function () {
    $customer = app(SaveCustomer::class)->handle(customerForm());
    $this->actingAs(User::factory()->create());

    Livewire::test(CustomerFormPage::class)->set('form', customerForm(['name' => 'Karim', 'phone' => '01811000002', 'nid' => '9999999999']))->call('save')->confirmNow()->assertHasNoErrors();
    expect(Customer::count())->toBe(2);

    $this->get(route('people.customers.show', $customer))->assertOk()->assertDontSee(__('settings.edit'));
    Livewire::test(CustomerFormPage::class, ['customer' => $customer])->assertForbidden();
    expect(fn () => app(SaveCustomer::class)->handle(customerForm(), $customer->id))->toThrow(AuthorizationException::class)
        ->and(fn () => app(DeletePerson::class)->handle($customer))->toThrow(AuthorizationException::class)
        ->and(fn () => app(SetPersonActive::class)->handle($customer, false))->toThrow(AuthorizationException::class);
});

it('changes a customer and logs what changed', function () {
    $customer = app(SaveCustomer::class)->handle(customerForm());

    Livewire::test(CustomerFormPage::class, ['customer' => $customer])->assertSet('form.nid', '1234567890')
        ->set('form.address', 'Savar')->call('save')->confirmNow()->assertHasNoErrors()->assertRedirect(route('people.customers.show', $customer));
    $this->get(route('people.customers.show', $customer))->assertSee('Savar');

    expect(ActivityLog::latest('id')->first())->action->toBe(LogAction::Updated)->old_values->toBe(['address' => 'Mirpur'])->new_values->toBe(['address' => 'Savar']);
});

it('deletes a customer nothing uses, and only switches off one that is used', function () {
    $unused = app(SaveCustomer::class)->handle(customerForm());
    $used = app(SaveCustomer::class)->handle(customerForm(['name' => 'Karim', 'phone' => '01811000002', 'nid' => '9999999999']));
    sellCng(buyCng([cngRow()])->units->sole(), ['customer_id' => (string) $used->id, 'sale_price' => '2000', 'down_payment' => '500']);

    Livewire::test(CustomerPage::class, ['customer' => $unused])->call('askToDelete')->confirmNow()->assertRedirect(route('people.customers'));
    expect($unused->fresh())->toBeNull();

    Livewire::test(CustomerPage::class, ['customer' => $used])->call('askToDelete')->confirmNow()->assertHasErrors('item')
        ->call('askToToggle')->confirmNow();
    expect($used->fresh()->is_active)->toBeFalse();
});

it('keeps the party on the line, also when the entry is reversed', function () {
    $customer = app(SaveCustomer::class)->handle(customerForm());
    $document = postParty(customerId: $customer->id);

    expect(app(LedgerService::class)->customerBalance($customer))->toBe('700.00');

    changeTestDocument($document, ['amount' => '500']);
    expect(app(LedgerService::class)->customerBalance($customer))->toBe('500.00')
        ->and(JournalLine::whereNotNull('customer_id')->count())->toBe(3);
});

it('never posts baki without a customer or dena without a supplier', function (AccountCode $code) {
    expect(fn () => EntryLine::debit(Account::fixed($code), '10'))->toThrow(InvalidArgumentException::class);
})->with([AccountCode::CustomerBaki, AccountCode::SupplierDena]);

it('shows the owner a customer who paid more than one instalment', function () {
    $contract = goldenSale();
    receiveKisti($contract, '1000');
    $last = receiveKisti($contract, '500');

    $this->get(route('people.customers.show', $contract->customer_id))->assertOk()->assertSee($last->receipt_no);
});
