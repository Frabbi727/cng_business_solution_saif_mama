<?php

use App\Actions\Expenses\SaveRecurringExpense;
use App\Livewire\Expenses\MonthlyPage;
use App\Livewire\Expenses\StaffPage;
use App\Livewire\Expenses\UnpaidPage;
use App\Livewire\Money\AccountsPage;
use App\Livewire\Parts\StockPage;
use App\Livewire\People\CustomersPage;
use App\Livewire\People\SuppliersPage;
use App\Livewire\Settings\ListsPage;
use App\Livewire\Settings\UsersPage;
use App\Models\Brand;
use App\Models\Customer;
use App\Models\MoneyAccount;
use App\Models\Part;
use App\Models\Staff;
use App\Models\Supplier;
use App\Models\User;
use Livewire\Livewire;

beforeEach(function () {
    $this->actingAs(User::factory()->owner()->create());
});

dataset('list pages', [
    'stock' => [StockPage::class, Part::class, fn (): array => partForm()],
    'customers' => [CustomersPage::class, Customer::class, fn (): array => ['name' => 'Karim', 'phone' => '01711000002', 'nid' => '9999999999', 'address' => '', 'guarantor_name' => '', 'guarantor_phone' => '']],
    'suppliers' => [SuppliersPage::class, Supplier::class, fn (): array => ['name' => 'Karim', 'phone' => '', 'address' => '']],
    'staff' => [StaffPage::class, Staff::class, fn (): array => ['name' => 'Karim', 'phone' => '']],
    'accounts' => [AccountsPage::class, MoneyAccount::class, fn (): array => ['name' => 'bKash', 'type' => 'mobile', 'bank_name' => '', 'branch' => '', 'account_number' => '']],
    'users' => [UsersPage::class, User::class, fn (): array => ['name' => 'Karim', 'phone' => '01711000002', 'role' => 'salesman', 'password' => 'karim-pass']],
    'lists' => [ListsPage::class, Brand::class, fn (): array => ['name' => 'Bajaj', 'parent_id' => '', 'used_for' => 'both', 'kind' => 'mobil']],
]);

it('keeps the form away from the list until it is asked for, and closes it once saved', function (string $page, string $model, array $form) {
    $before = $model::count();
    Livewire::test($page)->assertDontSeeHtml('wire:submit="save"')
        ->call('openForm')->assertSeeHtml('wire:submit="save"')
        ->set('form', $form)->call('save')->assertSeeHtml('wire:submit="save"')
        ->confirmNow()->assertHasNoErrors()->assertDontSeeHtml('wire:submit="save"')->assertSee($form['name']);

    expect($model::count())->toBe($before + 1);
})->with('list pages');

it('forgets what was typed and its errors when the form is closed', function (string $page) {
    Livewire::test($page)->call('openForm')->set('form.name', str_repeat('a', 81))->call('save')->assertHasErrors('form.name')
        ->call('closeForm')->assertHasNoErrors()->assertDontSeeHtml('wire:submit="save"')
        ->call('openForm')->assertSet('form.name', '');
})->with([[StockPage::class], [CustomersPage::class], [SuppliersPage::class], [StaffPage::class], [AccountsPage::class], [UsersPage::class], [ListsPage::class]]);

it('keeps the category, brand and unit for the next product', function () {
    $form = partForm();

    Livewire::test(StockPage::class)->call('openForm')->set('form', $form)->call('save')->confirmNow()
        ->call('openForm')->assertSet('form.category_id', $form['category_id'])->assertSet('form.name', '');
});

it('offers a salesman a new customer but no new product', function () {
    $this->actingAs(User::factory()->create());

    Livewire::test(CustomersPage::class)->assertSeeHtml('wire:click="openForm"');
    Livewire::test(StockPage::class)->assertDontSeeHtml('wire:click="openForm"')->call('openForm')->assertForbidden();
});

it('opens the same window to change an item, and forgets the item when it is closed', function (string $page, Closure $item) {
    Livewire::test($page)->call('edit', $item()->id)->assertSeeHtml('wire:submit="save"')->assertSet('form.name', 'Karim')
        ->call('closeForm')->assertDontSeeHtml('wire:submit="save"')->assertSet('editingId', null)
        ->call('openForm')->assertSet('form.name', '')->assertSet('editingId', null);
})->with([
    'users' => [UsersPage::class, fn () => User::factory()->create(['name' => 'Karim'])],
    'lists' => [ListsPage::class, fn () => Brand::query()->create(['name' => 'Karim', 'used_for' => 'both', 'is_active' => true])],
    'accounts' => [AccountsPage::class, fn () => addMoneyAccount('Karim')],
]);

it('asks for a new password in a window', function () {
    $user = User::factory()->create();

    Livewire::test(UsersPage::class)->assertDontSeeHtml('wire:submit="resetPassword"')
        ->call('startReset', $user->id)->assertSeeHtml('wire:submit="resetPassword"')->assertDontSeeHtml('wire:submit="save"')
        ->set('newPassword', 'short')->call('closeForm')->assertSet('newPassword', '')->assertDontSeeHtml('wire:submit="resetPassword"');
});

it('pays a bill and enters a monthly expense in a window', function () {
    $bill = recordExpense('4000', ['pay' => 'none']);
    $rent = app(SaveRecurringExpense::class)->handle([
        'name' => 'Shop rent', 'expense_category_id' => (string) expenseName()->id, 'division' => 'common', 'amount' => '18000',
        'staff_id' => '', 'day_of_month' => '5', 'starts_on' => today()->format('Y-m'), 'ends_on' => '',
    ]);

    Livewire::test(UnpaidPage::class)->assertDontSeeHtml('<dialog')->call('start', $bill->id)->assertSeeHtml('<dialog')->call('stop')->assertDontSeeHtml('<dialog');
    Livewire::test(MonthlyPage::class)->assertDontSeeHtml('<dialog')
        ->call('start', $rent->id, 'all')->assertSeeHtml('<dialog')->assertSeeHtml('wire:submit="save"')
        ->call('add')->assertSeeHtml('wire:submit="saveFixed"')->assertDontSeeHtml('wire:submit="save"')
        ->call('stop')->assertDontSeeHtml('<dialog');
});
