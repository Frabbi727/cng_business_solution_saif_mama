<?php

use App\Actions\Expenses\SaveRecurringExpense;
use App\Enums\ListType;
use App\Livewire\Expenses\FixedExpenseFormPage;
use App\Livewire\Expenses\MonthlyPage;
use App\Livewire\Expenses\StaffFormPage;
use App\Livewire\Expenses\UnpaidPage;
use App\Livewire\Money\AccountFormPage;
use App\Livewire\Parts\CountPage;
use App\Livewire\Parts\PartFormPage;
use App\Livewire\Parts\ReturnPage;
use App\Livewire\People\CustomerFormPage;
use App\Livewire\People\SupplierFormPage;
use App\Livewire\Settings\ListItemFormPage;
use App\Livewire\Settings\UserFormPage;
use App\Livewire\Settings\UsersPage;
use App\Models\Brand;
use App\Models\Customer;
use App\Models\MoneyAccount;
use App\Models\Part;
use App\Models\RecurringExpense;
use App\Models\Staff;
use App\Models\Supplier;
use App\Models\Unit;
use App\Models\User;
use Livewire\Livewire;

beforeEach(function () {
    $this->actingAs(User::factory()->owner()->create());
    $this->fixed = fn (array $change = []): array => [...[
        'name' => 'Shop rent', 'expense_category_id' => (string) expenseName()->id, 'division' => 'common', 'amount' => '18000',
        'staff_id' => '', 'day_of_month' => '5', 'starts_on' => today()->format('Y-m'), 'ends_on' => '',
    ], ...$change];
});

dataset('create pages', [
    'stock' => ['parts.stock', 'parts.stock.new', PartFormPage::class, Part::class, fn (): array => partForm()],
    'customers' => ['people.customers', 'people.customers.new', CustomerFormPage::class, Customer::class, fn (): array => ['name' => 'Karim', 'phone' => '01711000002', 'nid' => '9999999999', 'address' => '', 'guarantor_name' => '', 'guarantor_phone' => '']],
    'suppliers' => ['people.suppliers', 'people.suppliers.new', SupplierFormPage::class, Supplier::class, fn (): array => ['name' => 'Karim', 'phone' => '', 'address' => '']],
    'staff' => ['expenses.staff', 'expenses.staff.new', StaffFormPage::class, Staff::class, fn (): array => ['name' => 'Karim', 'phone' => '']],
    'accounts' => ['money.accounts', 'money.accounts.new', AccountFormPage::class, MoneyAccount::class, fn (): array => ['name' => 'bKash', 'type' => 'mobile', 'bank_name' => '', 'branch' => '', 'account_number' => '']],
    'users' => ['settings.users', 'settings.users.new', UserFormPage::class, User::class, fn (): array => ['name' => 'Karim', 'phone' => '01711000002', 'role' => 'salesman', 'password' => 'karim-pass']],
    'monthly expenses' => ['expenses.monthly', 'expenses.monthly.new', FixedExpenseFormPage::class, RecurringExpense::class, fn (): array => ($this->fixed)()],
]);

it('keeps the form off the list, on a page of its own, and leaves that page once saved', function (string $list, string $create, string $page, string $model, array $form) {
    $before = $model::count();
    $this->get(route($list))->assertOk()->assertSee('href="'.route($create).'"', false)->assertDontSee('wire:submit', false);
    $this->get(route($create))->assertOk()->assertSee('wire:submit="save"', false)->assertSee('href="'.route($list).'"', false);

    Livewire::test($page)->set('form', $form)->call('save')->assertNoRedirect()->confirmNow()->assertHasNoErrors()->assertRedirect();

    expect($model::count())->toBe($before + 1)->and(session('toast'))->toBe(__('settings.saved'));
    $this->get(route($list))->assertSee($form['name']);
})->with('create pages');

it('stays on the form and shows what is wrong', function (string $list, string $create, string $page, string $model, array $form) {
    $before = $model::count();
    Livewire::test($page)->set('form.name', str_repeat('a', 81))->call('save')->assertHasErrors('form.name')->assertNoRedirect();

    expect($model::count())->toBe($before);
})->with('create pages');

it('shows the message of a saved form on the page that opens next', function () {
    $this->withSession(['toast' => 'All is saved'])->get(route('people.customers'))->assertSee('All is saved');
});

it('adds products one after another, keeping the category, brand and unit', function () {
    $form = partForm();

    Livewire::test(PartFormPage::class)->set('form', $form)->call('saveAndAddAnother')->confirmNow()->assertHasNoErrors()->assertNoRedirect()->assertDispatched('toast')
        ->assertSet('form.category_id', $form['category_id'])->assertSet('form.unit_id', $form['unit_id'])->assertSet('form.name', '');

    expect(Part::count())->toBe(1);
});

it('lets a salesman add a customer but no product, and change neither', function () {
    [$customer, $part] = [Customer::factory()->create(), Part::factory()->create()];
    $this->actingAs(User::factory()->create());

    $this->get(route('people.customers'))->assertSee(route('people.customers.new'))->assertDontSee(route('people.customers.edit', $customer));
    $this->get(route('people.customers.new'))->assertOk();
    $this->get(route('people.customers.edit', $customer))->assertForbidden();
    $this->get(route('parts.stock'))->assertDontSee(route('parts.stock.new'))->assertDontSee(route('parts.stock.edit', $part));
    $this->get(route('parts.stock.new'))->assertForbidden();
    Livewire::test(PartFormPage::class)->assertForbidden();
    Livewire::test(CustomerFormPage::class, ['customer' => $customer])->assertForbidden();
});

it('changes an item on its own page, reached from the row', function (string $list, string $edit, string $page, string $parameter, Closure $item) {
    $item = $item->call($this);
    $this->get(route($list))->assertSee('href="'.route($edit, $item).'"', false);
    $this->get(route($edit, $item))->assertOk()->assertSee('wire:submit="save"', false);

    Livewire::test($page, [$parameter => $item])->assertSet('form.name', 'Karim')->set('form.name', 'Karim Mia')->call('save')->confirmNow()->assertHasNoErrors()->assertRedirect();

    expect($item->fresh()->name)->toBe('Karim Mia');
})->with([
    'stock' => ['parts.stock', 'parts.stock.edit', PartFormPage::class, 'part', fn () => Part::factory()->create(['name' => 'Karim'])],
    'customers' => ['people.customers', 'people.customers.edit', CustomerFormPage::class, 'customer', fn () => Customer::factory()->create(['name' => 'Karim'])],
    'suppliers' => ['people.suppliers', 'people.suppliers.edit', SupplierFormPage::class, 'supplier', fn () => Supplier::factory()->create(['name' => 'Karim'])],
    'staff' => ['expenses.staff', 'expenses.staff.edit', StaffFormPage::class, 'staff', fn () => Staff::factory()->create(['name' => 'Karim'])],
    'users' => ['settings.users', 'settings.users.edit', UserFormPage::class, 'user', fn () => User::factory()->create(['name' => 'Karim'])],
    'accounts' => ['money.accounts', 'money.accounts.edit', AccountFormPage::class, 'moneyAccount', fn () => addMoneyAccount('Karim')],
    'monthly expenses' => ['expenses.monthly', 'expenses.monthly.edit', FixedExpenseFormPage::class, 'recurringExpense', fn () => app(SaveRecurringExpense::class)->handle(($this->fixed)(['name' => 'Karim']))],
]);

it('adds and changes an item of the chosen list, and goes back to that list', function () {
    $this->get(route('settings.lists', ['tab' => 'units']))->assertSee('href="'.route('settings.lists.new', 'units').'"', false)->assertDontSee('wire:submit', false);
    Livewire::test(ListItemFormPage::class, ['list' => ListType::Units])->set('form.name', 'Bottle')->call('save')->confirmNow()->assertRedirect(route('settings.lists', ['tab' => 'units']));

    $unit = Unit::query()->where('name', 'Bottle')->sole();
    $this->get(route('settings.lists', ['tab' => 'units']))->assertSee('href="'.route('settings.lists.edit', ['units', $unit->id]).'"', false);
    Livewire::test(ListItemFormPage::class, ['list' => ListType::Units, 'item' => $unit->id])->assertSet('form.name', 'Bottle')->set('form.name', 'Can')->call('save')->confirmNow()->assertHasNoErrors();
    expect($unit->fresh()->name)->toBe('Can');

    $this->get('/settings/lists/nothing/new')->assertNotFound();
    $this->get(route('settings.lists.edit', ['units', 999999]))->assertNotFound();
});

it('adds list items one after another under the same parent', function () {
    $brand = Brand::query()->create(['name' => 'Bajaj', 'used_for' => 'cng', 'is_active' => true]);

    Livewire::test(ListItemFormPage::class, ['list' => ListType::CngModels])->set('form.parent_id', (string) $brand->id)->set('form.name', 'RE')->call('saveAndAddAnother')->confirmNow()
        ->assertHasNoErrors()->assertNoRedirect()->assertSet('form.name', '')->assertSet('form.parent_id', (string) $brand->id);
});

it('asks for a new password in a window', function () {
    $user = User::factory()->create();

    Livewire::test(UsersPage::class)->assertDontSeeHtml('wire:submit="resetPassword"')
        ->call('startReset', $user->id)->assertSeeHtml('wire:submit="resetPassword"')
        ->set('newPassword', 'short')->call('closeForm')->assertSet('newPassword', '')->assertDontSeeHtml('wire:submit="resetPassword"');
});

it('pays a bill and enters a monthly expense in a window', function () {
    $bill = recordExpense('4000', ['pay' => 'none']);
    $rent = app(SaveRecurringExpense::class)->handle(($this->fixed)());

    Livewire::test(UnpaidPage::class)->assertDontSeeHtml('<dialog')->call('start', $bill->id)->assertSeeHtml('<dialog')->call('stop')->assertDontSeeHtml('<dialog');
    Livewire::test(MonthlyPage::class)->assertDontSeeHtml('<dialog')
        ->call('start', $rent->id, 'all')->assertSeeHtml('<dialog')->assertSeeHtml('wire:submit="save"')
        ->call('stop')->assertDontSeeHtml('<dialog');
});

it('keeps returns, counts and the cost of a CNG apart from their forms', function (string $list, string $create, string $page) {
    $this->get(route($list))->assertOk()->assertSee('href="'.route($create).'"', false)->assertDontSee('wire:submit', false);
    $this->get(route($create))->assertOk()->assertSee('href="'.route($list).'"', false);
    Livewire::test($page)->assertOk();
})->with([
    'returns' => ['parts.returns', 'parts.returns.new', ReturnPage::class],
    'counts' => ['parts.count', 'parts.count.new', CountPage::class],
]);

it('adds a cost to a CNG on its own page', function () {
    $unit = buyCng([cngRow()])->units->sole();

    $this->get(route('cng.stock.show', $unit))->assertSee('href="'.route('cng.stock.cost', $unit).'"', false)->assertDontSee('wire:submit', false);
    $this->get(route('cng.stock.cost', $unit))->assertOk()->assertSee('wire:submit="save"', false);
    $this->actingAs(User::factory()->create())->get(route('cng.stock.cost', $unit))->assertForbidden();
    $this->get(route('cng.stock.show', $unit))->assertDontSee(route('cng.stock.cost', $unit));
});

it('shows the head of a customer with tabs for each kind of record', function () {
    $customer = Customer::factory()->create();

    $this->get(route('people.customers.show', $customer))->assertOk()->assertSee('role="tablist"', false)
        ->assertSeeInOrder(['id="tab-history"', 'id="tab-bills"', 'id="tab-contracts"'], false)->assertDontSee('id="tab-advance"', false)
        ->assertSee('href="'.route('people.customers.edit', $customer).'"', false);
});
