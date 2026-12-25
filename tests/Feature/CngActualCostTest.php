<?php

use App\Actions\Cng\AddUnitCosts;
use App\Actions\Cng\CorrectPurchase;
use App\Actions\Cng\CorrectUnitCost;
use App\Enums\AccountCode;
use App\Enums\UnitCostType;
use App\Enums\UnitStatus;
use App\Models\CngUnit;
use App\Models\CngUnitCost;
use App\Models\MoneyAccount;
use App\Models\Purchase;
use App\Models\User;
use App\Services\AccountsChecker;
use App\Services\LedgerService;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-20 11:00', 'Asia/Dhaka'));
    $this->actingAs(User::factory()->owner()->create());
    $this->cash = MoneyAccount::query()->orderBy('id')->firstOrFail();
    recordMoney('owner_in', '1000000', ['date' => '2026-12-01']);
    $this->addCost = fn (CngUnit $unit, array $data = []): CngUnitCost => addUnitCost($unit->id, ['type' => 'decoration', 'name' => '', 'amount' => '500', 'date' => '2026-12-10', 'note' => '', 'lines' => cashLine(), ...$data]);
});

afterEach(fn () => expect(app(AccountsChecker::class)->run())->toBe([]));

it('adds carrying and decoration to the cost, and never to what the supplier is owed', function (string $carrying, string $decoration, string $total, string $cash) {
    $purchase = buyCng([cngRow(['price' => '300000', 'carrying' => $carrying, 'decoration' => $decoration])], ['paid_now' => '200000']);

    expect($purchase->units->sole()->total_cost)->toBe($total)
        ->and(balanceOf(AccountCode::CngStock))->toBe($total)
        ->and($this->cash->balance())->toBe($cash)
        ->and(app(LedgerService::class)->supplierBalance($purchase->supplier))->toBe('100000.00');
})->with([
    'both' => ['3,000', '5,000', '308000.00', '792000.00'],
    'carrying' => ['3000', '', '303000.00', '797000.00'],
    'decoration' => ['', '5000', '305000.00', '795000.00'],
    'none' => ['', '', '300000.00', '800000.00'],
]);

it('refuses a wrong carrying or decoration amount', function (string $field, string $amount) {
    try {
        buyCng([cngRow([$field => $amount])]);
        $this->fail('The purchase was saved.');
    } catch (ValidationException $exception) {
        expect($exception->errors())->toHaveKey("units.0.{$field}");
    }
})->with(['carrying', 'decoration'])->with(['abc', '-5']);

it('buys one CNG at a time', function () {
    expect(fn () => buyCng([cngRow(), cngRow()]))->toThrow(ValidationException::class, __('cng.one_at_a_time'))
        ->and(fn () => buyCng([]))->toThrow(ValidationException::class)
        ->and(Purchase::count())->toBe(0);
});

it('works out the other cost itself', function () {
    expect(buyCng([cngRow(['carrying' => '100', 'decoration' => '50'])], ['extra_cost' => '9999'])->extra_cost)->toBe('150.00');
});

it('corrects an old purchase of several CNGs, but adds none to it', function () {
    $rows = [cngRow(['carrying' => '10']), cngRow(['decoration' => '20'])];
    $purchase = oldPurchase($rows);
    $ids = $purchase->units()->orderBy('id')->pluck('id');
    $rows = [[...$rows[0], 'id' => $ids[0], 'carrying' => '15'], [...$rows[1], 'id' => $ids[1]]];
    $data = ['supplier_id' => $purchase->supplier_id];
    correctDocument(CorrectPurchase::class, $purchase, purchaseForm($rows, $data));

    expect($purchase->units()->orderBy('id')->pluck('total_cost')->all())->toBe(['1015.00', '1020.00'])->and($purchase->fresh()->extra_cost)->toBe('35.00')
        ->and(fn () => correctDocument(CorrectPurchase::class, $purchase, purchaseForm([...$rows, cngRow()], $data)))->toThrow(ValidationException::class, __('cng.none_added'))
        ->and(fn () => correctDocument(CorrectPurchase::class, $purchase, purchaseForm([$rows[0], cngRow()], $data)))->toThrow(ValidationException::class, __('cng.none_added'));
});

it('updates the profit when the decoration of a sold CNG is corrected', function () {
    $row = cngRow(['price' => '300000', 'decoration' => '5000']);
    $purchase = buyCng([$row]);
    $sale = sellCng($purchase->units->sole());
    correctDocument(CorrectPurchase::class, $purchase, purchaseForm([[...$row, 'id' => $purchase->units->sole()->id, 'decoration' => '7000']], ['supplier_id' => $purchase->supplier_id]));

    expect($sale->fresh()->unit_cost)->toBe('307000.00')->and($purchase->units()->sole()->status)->toBe(UnitStatus::Sold);
});

it('adds each kind of cost', function (UnitCostType $type) {
    $unit = buyCng([cngRow()])->units->sole();
    $cost = ($this->addCost)($unit, ['type' => $type->value, 'name' => 'Papers']);

    expect($unit->fresh()->total_cost)->toBe('1500.00')->and($cost->fresh()->type)->toBe($type);
})->with(UnitCostType::cases());

it('needs words only for another cost', function () {
    $unit = buyCng([cngRow()])->units->sole();

    expect(($this->addCost)($unit)->name)->toBeNull()
        ->and(($this->addCost)($unit, ['type' => 'carrying'])->name)->toBeNull()
        ->and(fn () => ($this->addCost)($unit, ['type' => 'other']))->toThrow(ValidationException::class, __('cng.cost_name_missing'))
        ->and(fn () => ($this->addCost)($unit, ['name' => str_repeat('a', 81)]))->toThrow(ValidationException::class);
});

it('can turn another cost into decoration', function () {
    $unit = buyCng([cngRow()])->units->sole();
    $cost = ($this->addCost)($unit, ['type' => 'other', 'name' => 'Bumper']);
    $form = fn (string $type): array => ['type' => $type, 'name' => 'Bumper', 'amount' => '500', 'date' => '2026-12-10', 'note' => '', 'lines' => cashLine()];
    expect(fn () => correctDocument(CorrectUnitCost::class, $cost, $form('paint')))->toThrow(ValidationException::class, __('cng.choose_cost_type'));
    correctDocument(CorrectUnitCost::class, $cost, ['type' => 'decoration', 'name' => '', 'amount' => '500', 'date' => '2026-12-10', 'note' => '', 'lines' => cashLine()]);

    expect($cost->fresh())->type->toBe(UnitCostType::Decoration)->name->toBeNull()->and($unit->fresh()->total_cost)->toBe('1500.00');
});

it('keeps every total when the new columns are taken away and put back', function () {
    $purchase = oldPurchase([cngRow(['carrying' => '10', 'decoration' => '5']), cngRow(['carrying' => '20'])]);
    ($this->addCost)($purchase->units[0]);
    $totals = DB::table('cng_units')->orderBy('id')->pluck('total_cost')->all();
    $migration = require database_path('migrations/2026_12_31_000100_split_carrying_and_decoration_cost.php');

    $migration->down();
    expect(DB::table('cng_units')->orderBy('id')->pluck('extra_share')->all())->toBe(['15.00', '20.00'])
        ->and(DB::table('cng_unit_costs')->sole()->name)->not->toBeEmpty();

    $migration->up();
    expect(DB::table('cng_units')->orderBy('id')->pluck('carrying_cost')->all())->toBe(['15.00', '20.00'])
        ->and(DB::table('cng_units')->pluck('decoration_cost')->unique()->all())->toBe(['0.00'])
        ->and(DB::table('cng_unit_costs')->sole()->type)->toBe('other')
        ->and(DB::table('cng_units')->orderBy('id')->pluck('total_cost')->all())->toBe($totals);
});

it('never sends the parts of the cost with the CNG', function () {
    $unit = buyCng([cngRow(['carrying' => '10', 'decoration' => '5'])])->units->sole()->fresh();

    expect($unit->toArray())->not->toHaveKeys(['purchase_price'])->not->toHaveKeys(['carrying_cost'])->not->toHaveKeys(['decoration_cost'])->not->toHaveKeys(['total_cost']);
});

it('does not add a CNG to an old purchase when one is sent twice', function () {
    $rows = [cngRow(), cngRow()];
    $purchase = oldPurchase($rows);
    $id = $purchase->units()->orderBy('id')->value('id');

    expect(fn () => correctDocument(CorrectPurchase::class, $purchase, purchaseForm([[...$rows[0], 'id' => $id], [...cngRow(), 'id' => $id]], ['supplier_id' => $purchase->supplier_id])))
        ->toThrow(ValidationException::class, __('cng.none_added'));
});

it('saves several costs together, each as its own', function () {
    $unit = buyCng([cngRow()])->units->sole();
    $bank = addMoneyAccount('City Bank', 'bank');
    recordMoney('owner_in', '10000', ['date' => '2026-12-01', 'money_account_id' => $bank->id]);
    app(AddUnitCosts::class)->handle((string) Str::uuid(), $unit->id, [
        'date' => '2026-12-10', 'note' => '', 'costs' => [['type' => 'decoration', 'name' => 'Bumper', 'amount' => '5,000'], ['type' => 'decoration', 'name' => 'Seat', 'amount' => '500'], ['type' => 'carrying', 'name' => '', 'amount' => '2500']],
        'lines' => [['money_account_id' => $this->cash->id, 'amount' => '6000'], ['money_account_id' => $bank->id, 'amount' => '2000']],
    ]);
    $costs = CngUnitCost::query()->with('paymentLines')->orderBy('id')->get();

    expect($costs->map(fn (CngUnitCost $cost): array => [$cost->type, $cost->amount, $cost->paymentLines->pluck('amount')->all()])->all())
        ->toBe([[UnitCostType::Decoration, '5000.00', ['5000.00']], [UnitCostType::Decoration, '500.00', ['500.00']], [UnitCostType::Carrying, '2500.00', ['500.00', '2000.00']]])
        ->and($unit->fresh()->total_cost)->toBe('9000.00')->and($bank->balance())->toBe('8000.00')->and($this->cash->balance())->toBe('994000.00');

    correctDocument(CorrectUnitCost::class, $costs[2], null);
    expect($unit->fresh()->total_cost)->toBe('6500.00')->and($bank->balance())->toBe('10000.00');
});

it('saves none of the costs when one is wrong', function (array $costs, string $field) {
    $unit = buyCng([cngRow()])->units->sole();

    try {
        app(AddUnitCosts::class)->handle((string) Str::uuid(), $unit->id, ['date' => '2026-12-10', 'note' => '', 'costs' => $costs, 'lines' => cashLine()]);
        $this->fail('The costs were saved.');
    } catch (ValidationException $exception) {
        expect($exception->errors())->toHaveKey($field);
    }

    expect(CngUnitCost::count())->toBe(0);
})->with([
    'no costs' => [[], 'costs'],
    'not a list of costs' => [['x'], 'costs'],
    'no amount' => [[['type' => 'decoration', 'amount' => '500'], ['type' => 'carrying', 'amount' => '']], 'costs.1.amount'],
    'wrong amount' => [[['type' => 'decoration', 'amount' => '500'], ['type' => 'carrying', 'amount' => 'abc']], 'costs.1.amount'],
    'unknown kind' => [[['type' => 'decoration', 'amount' => '500'], ['type' => 'paint', 'amount' => '100']], 'costs.1.type'],
    'another cost without words' => [[['type' => 'decoration', 'amount' => '500'], ['type' => 'other', 'amount' => '100']], 'costs.1.name'],
]);
