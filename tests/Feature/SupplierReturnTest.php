<?php

use App\Actions\Parts\CorrectPartsPurchase;
use App\Actions\Parts\CorrectSupplierReturn;
use App\Actions\Parts\ReturnToSupplier;
use App\Enums\AccountCode;
use App\Livewire\Parts\EditSupplierReturnPage;
use App\Livewire\Parts\NewSupplierReturnPage;
use App\Livewire\Parts\SupplierReturnsPage;
use App\Models\Account;
use App\Models\ActivityLog;
use App\Models\JournalLine;
use App\Models\MoneyAccount;
use App\Models\Part;
use App\Models\Supplier;
use App\Models\SupplierReturn;
use App\Models\User;
use App\Services\AccountsChecker;
use App\Services\LedgerService;
use App\Support\Money;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;

beforeEach(function () {
    $this->travelTo('2026-12-20 12:00');
    $this->actingAs(User::factory()->owner()->create());
    recordMoney('owner_in', '100000', ['date' => '2026-12-01']);
    $this->supplier = Supplier::factory()->create(['name' => 'Dhaka Lubricants']);
    $this->part = Part::factory()->create(['name' => 'Super 4T']);
    $this->purchase = buyParts([partRow($this->part, '10', '5000')], ['date' => '2026-12-05', 'supplier_id' => $this->supplier->id]);
    $this->form = fn (array $data = []): array => [...[
        'date' => '2026-12-10', 'supplier_id' => (string) $this->supplier->id, 'items' => [['part_id' => (string) $this->part->id, 'qty' => '4', 'value' => '2200']],
        'refund' => '200', 'lines' => [['money_account_id' => (string) MoneyAccount::query()->orderBy('id')->value('id'), 'amount' => '']], 'note' => '',
    ], ...$data];
    $this->giveBack = fn (array $data = []): SupplierReturn => app(ReturnToSupplier::class)->handle((string) Str::uuid(), ($this->form)($data));
    $this->book = fn (AccountCode $code): string => Money::add((string) JournalLine::query()->where('account_id', Account::fixed($code)->id)->selectRaw('coalesce(sum(debit - credit), 0)::text as sum')->value('sum'), '0');
    $this->dena = fn (): string => app(LedgerService::class)->supplierBalance($this->supplier);
});

it('takes the goods out of stock at their cost, lowers what we owe and takes in the money', function () {
    $cash = MoneyAccount::query()->orderBy('id')->first();
    $before = $cash->balance();
    $return = ($this->giveBack)();

    expect($this->part->fresh())->qty_on_hand->toBe('6.000')->stock_value->toBe('3000.00')
        ->and(($this->dena)())->toBe('3000.00')
        ->and($cash->fresh()->balance())->toBe(Money::add($before, '200'))
        ->and(($this->book)(AccountCode::PartsStock))->toBe('3000.00')
        ->and(($this->book)(AccountCode::StockLoss))->toBe('-200.00')
        ->and($return->value)->toBe('2200.00')->and($return->refund)->toBe('200.00')
        ->and(app(AccountsChecker::class)->run())->toBe([]);
});

it('counts it as a loss when the supplier gives less than the goods cost', function () {
    ($this->giveBack)(['items' => [['part_id' => (string) $this->part->id, 'qty' => '4', 'value' => '1500']], 'refund' => '']);

    expect(($this->book)(AccountCode::StockLoss))->toBe('500.00')->and(($this->dena)())->toBe('3500.00')->and(app(AccountsChecker::class)->run())->toBe([]);
});

it('leaves an advance when more goes back than we owe', function () {
    buyParts([partRow($this->part, '1', '500')], ['date' => '2026-12-06', 'supplier_id' => $this->supplier->id, 'paid_now' => '5500']);
    ($this->giveBack)(['refund' => '']);

    expect(($this->dena)())->toBe('-2200.00');
});

it('refuses a wrong return', function (array $change, string $field) {
    $change = isset($change['row']) ? ['items' => [['part_id' => (string) $this->part->id, 'qty' => '4', 'value' => '2200', ...$change['row']]]] : $change;

    try {
        ($this->giveBack)($change);
        $this->fail('It was saved.');
    } catch (ValidationException $exception) {
        expect($exception->errors())->toHaveKey($field);
    }

    expect(SupplierReturn::count())->toBe(0)->and($this->part->fresh()->qty_on_hand)->toBe('10.000');
})->with([
    'no supplier' => [['supplier_id' => ''], 'supplier_id'],
    'nothing given back' => [['items' => []], 'items'],
    'no quantity' => [['row' => ['qty' => '']], 'items.0.qty'],
    'more than in stock' => [['row' => ['qty' => '11']], 'items.0.qty'],
    'no value' => [['row' => ['value' => '']], 'items.0.value'],
    'more money than the value' => [['refund' => '2201'], 'refund'],
    'a day to come' => [['date' => '2026-12-21'], 'date'],
    'before the goods were bought' => [['date' => '2026-12-04'], 'item'],
]);

it('works out the cost again when the purchase before it is corrected', function () {
    ($this->giveBack)();
    correctDocument(CorrectPartsPurchase::class, $this->purchase, partsPurchaseForm([partRow($this->part, '10', '6000')], ['date' => '2026-12-05', 'supplier_id' => $this->supplier->id]));

    expect(SupplierReturn::sole()->items->sole()->cost)->toBe('2400.00')
        ->and(($this->book)(AccountCode::StockLoss))->toBe('200.00')
        ->and($this->part->fresh()->stock_value)->toBe('3600.00')
        ->and(app(AccountsChecker::class)->run())->toBe([]);
});

it('can be corrected and deleted, and then the books are as if it never happened', function () {
    $return = ($this->giveBack)();
    correctDocument(CorrectSupplierReturn::class, $return, ($this->form)(['items' => [['part_id' => (string) $this->part->id, 'qty' => '2', 'value' => '1000']], 'refund' => '']));

    expect($this->part->fresh()->qty_on_hand)->toBe('8.000')->and(($this->dena)())->toBe('4000.00')->and(app(AccountsChecker::class)->run())->toBe([]);

    correctDocument(CorrectSupplierReturn::class, $return->fresh(), null);

    expect($this->part->fresh())->qty_on_hand->toBe('10.000')->stock_value->toBe('5000.00')
        ->and(($this->dena)())->toBe('5000.00')->and(($this->book)(AccountCode::StockLoss))->toBe('0.00')
        ->and($return->fresh()->isCancelled())->toBeTrue()
        ->and(app(AccountsChecker::class)->run())->toBe([]);
});

it('suggests the price last paid, shows a full summary and then saves once', function () {
    $page = Livewire::withQueryParams(['supplier' => (string) $this->supplier->id])->test(NewSupplierReturnPage::class)
        ->assertSet('form.supplier_id', (string) $this->supplier->id)->set('form.date', '2026-12-10')
        ->call('addPart', $this->part->id)->set('form.items.0.qty', '4')->assertSet('form.items.0.value', '2000.00')
        ->set('form.items.0.value', '2200')->set('form.refund', '200')->call('save')->assertHasNoErrors()
        ->assertSet('confirmReview.facts.1.value', 'Dhaka Lubricants')
        ->assertSee('Super 4T')->assertSee('৳2,200')->assertSee('৳3,000');

    expect(SupplierReturn::count())->toBe(0);
    $page->confirmNow()->assertHasNoErrors()->assertRedirect(route('parts.supplier-returns'));
    expect(SupplierReturn::sole()->value)->toBe('2200.00')->and(ActivityLog::query()->latest('id')->first()->summary_data['name'])->toBe('Dhaka Lubricants');

    Livewire::test(SupplierReturnsPage::class)->assertSee('Dhaka Lubricants')->assertSee('৳2,200');
    Livewire::test(EditSupplierReturnPage::class, ['supplierReturn' => SupplierReturn::sole()])->assertSet('form.refund', '200.00')->assertSet('form.items.0.qty', '4');
    $this->get(route('people.suppliers.show', $this->supplier))->assertOk()->assertSee(route('parts.supplier-returns.edit', SupplierReturn::sole()));
});

it('is for the owner only', function () {
    $return = ($this->giveBack)();
    $this->actingAs(User::factory()->create());

    foreach ([route('parts.supplier-returns'), route('parts.supplier-returns.new'), route('parts.supplier-returns.edit', $return)] as $url) {
        $this->get($url)->assertForbidden();
    }
    expect(fn () => ($this->giveBack)())->toThrow(AuthorizationException::class);
});
