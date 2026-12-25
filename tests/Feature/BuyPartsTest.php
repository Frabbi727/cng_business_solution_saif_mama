<?php

use App\Actions\Cng\CorrectPurchase;
use App\Actions\Parts\BuyParts;
use App\Actions\Parts\CorrectPartsPurchase;
use App\Enums\AccountCode;
use App\Enums\Division;
use App\Exceptions\BelowZeroException;
use App\Livewire\Parts\BuyPage;
use App\Livewire\Parts\EditPartsPurchasePage;
use App\Models\ActivityLog;
use App\Models\JournalLine;
use App\Models\MoneyAccount;
use App\Models\Part;
use App\Models\Purchase;
use App\Models\Supplier;
use App\Models\User;
use App\Services\AccountsChecker;
use App\Services\LedgerService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;

beforeEach(function () {
    $this->actingAs(User::factory()->owner()->create());
    $this->cash = MoneyAccount::query()->orderBy('id')->firstOrFail();
    recordMoney('owner_in', '1000000', ['date' => '2026-12-01']);
    [$this->mobil, $this->shoe] = Part::factory()->count(2)->create()->all();
});

afterEach(fn () => expect(app(AccountsChecker::class)->run())->toBe([]));

it('buys 100 at 500 for cash (golden step 6)', function () {
    $purchase = buyParts([partRow($this->mobil, '100', '50,000')], ['paid_now' => '50000']);

    expect($purchase)->purchase_no->toBe('P-00001')->division->toBe(Division::Parts)
        ->and(stockOf($this->mobil))->toBe(['100.000', '50000.00'])
        ->and($this->cash->balance())->toBe('950000.00')
        ->and(balanceOf(AccountCode::PartsStock))->toBe('50000.00')->and(balanceOf(AccountCode::CngStock))->toBe('0.00')
        ->and(app(LedgerService::class)->supplierBalance($purchase->supplier))->toBe('0.00')
        ->and(JournalLine::query()->where('division', '<>', Division::Parts)->whereHas('entry', fn ($entry) => $entry->where('event', 'purchase'))->count())->toBe(0);
});

it('shares the extra cost by the value of each line, and the last takes the rest', function (array $totals, string $extra, array $shares) {
    $rows = array_map(fn (string $total): array => partRow(Part::factory()->create(), '1', $total), $totals);
    $purchase = buyParts($rows, ['extra_cost' => $extra]);

    expect($purchase->items()->orderBy('id')->pluck('extra_share')->all())->toBe($shares)
        ->and(balanceOf(AccountCode::PartsStock))->toBe(bcadd(array_reduce($totals, fn (string $sum, string $total): string => bcadd($sum, $total, 2), '0'), $extra, 2));
})->with([
    'by value' => [['3000', '1000'], '200', ['150.00', '50.00']],
    'rounding' => [['100', '100', '100'], '100', ['33.33', '33.33', '33.34']],
    'less than a paisa each' => [['100', '100', '100', '100'], '0.02', ['0.00', '0.01', '0.00', '0.01']],
]);

it('moves the average when buying again at a new price', function () {
    buyParts([partRow($this->mobil, '100', '50000')]);
    buyParts([partRow($this->mobil, '1.5', '900'), partRow($this->shoe, '2', '300')], ['extra_cost' => '12']);

    expect(stockOf($this->mobil))->toBe(['101.500', '50909.00'])->and(stockOf($this->shoe))->toBe(['2.000', '303.00'])
        ->and($this->mobil->averageCost())->toBe('501.57');
});

it('is paid in part, not at all, or from an advance', function (string $paid, string $dena) {
    $supplier = Supplier::factory()->create();
    buyParts([partRow($this->mobil, '10', '5000')], ['supplier_id' => $supplier->id, 'paid_now' => $paid]);
    expect(app(LedgerService::class)->supplierBalance($supplier))->toBe($dena);

    buyParts([partRow($this->mobil, '10', '5000')], ['supplier_id' => $supplier->id]);
    expect(app(LedgerService::class)->supplierBalance($supplier))->toBe(bcadd($dena, '5000', 2));
})->with([['2000', '3000.00'], ['', '5000.00'], ['7000', '-2000.00']]);

it('refuses missing or wrong details', function (array $row, array $data, string $field) {
    $rows = $row === [] ? [] : [[...partRow($this->mobil, '1', '100'), ...$row]];
    $form = partsPurchaseForm($rows, ['supplier_id' => (string) Supplier::factory()->create()->id, ...$data]);

    Livewire::test(BuyPage::class)->set('form', $form)->call('save')->assertHasErrors("form.{$field}");
})->with([
    'nothing bought' => [[], [], 'items'],
    'unknown product' => [['part_id' => '99999'], [], 'items.0.part_id'],
    'four decimals' => [['qty' => '1.2345'], [], 'items.0.qty'],
    'no quantity' => [['qty' => ''], [], 'items.0.qty'],
    'no price' => [['total' => '0'], [], 'items.0.total'],
    'no supplier' => [['qty' => '1'], ['supplier_id' => ''], 'supplier_id'],
    'future' => [['qty' => '1'], ['date' => '2099-01-01'], 'date'],
]);

it('refuses a product twice, and one that is switched off', function () {
    expect(fn () => buyParts([partRow($this->mobil, '1', '10'), partRow($this->mobil, '1', '10')]))->toThrow(ValidationException::class);
    $this->shoe->update(['is_active' => false]);
    expect(fn () => buyParts([partRow($this->shoe, '1', '10')]))->toThrow(ValidationException::class)->and(Purchase::count())->toBe(0);
});

it('is filled in on the page by searching for products', function () {
    $supplier = Supplier::factory()->create();
    $page = Livewire::test(BuyPage::class)->set('partSearch', $this->mobil->name)->assertSee($this->mobil->name)->assertDontSee($this->shoe->name)
        ->call('addPart', $this->mobil->id)->assertSet('partSearch', '')->call('addPart', $this->mobil->id)->assertCount('form.items', 1)
        ->call('addPart', $this->shoe->id)->assertCount('form.items', 1)->call('removeItem', 0)->assertCount('form.items', 0)->call('addPart', $this->mobil->id)
        ->set('form.items.0.qty', '১০')->set('form.items.0.total', '5000')->set('form.supplier_id', (string) $supplier->id)->set('form.paid_now', '1000')
        ->call('save')->assertHasNoErrors();

    expect(json_encode($page->get('confirmReview'), JSON_UNESCAPED_UNICODE))->toContain('৳5,000')->toContain('৳4,000');
    $page->confirmNow()->assertHasNoErrors()->assertRedirect(route('parts.stock.show', $this->mobil));
    expect(stockOf($this->mobil))->toBe(['10.000', '5000.00']);
});

it('asks before an account goes below zero, and saves a double tap once', function () {
    expect(fn () => buyParts([partRow($this->mobil, '1', '2000000')], ['paid_now' => '2000000'], acceptBelowZero: false))->toThrow(BelowZeroException::class);
    expect(stockOf($this->mobil))->toBe(['0.000', '0.00']);

    $form = partsPurchaseForm([partRow($this->mobil, '1', '100')], ['supplier_id' => Supplier::factory()->create()->id]);
    $id = (string) Str::uuid();
    app(BuyParts::class)->handle($id, $form);
    app(BuyParts::class)->handle($id, $form);
    expect(Purchase::count())->toBe(1)->and(stockOf($this->mobil))->toBe(['1.000', '100.00']);
});

it('gives the same books after a correction as entering it right at first', function () {
    $supplier = Supplier::factory()->create();
    $purchase = buyParts([partRow($this->mobil, '10', '900'), partRow($this->shoe, '4', '80')], ['paid_now' => '100']);
    $right = partsPurchaseForm([partRow($this->mobil, '12', '1000')], ['supplier_id' => $supplier->id, 'date' => '2026-12-05', 'extra_cost' => '50', 'paid_now' => '700']);

    correctDocument(CorrectPartsPurchase::class, $purchase, $right);
    [$books, $stock] = [bookBalances(), stockOf($this->mobil)];
    expect($stock)->toBe(['12.000', '1050.00'])->and(stockOf($this->shoe))->toBe(['0.000', '0.00']);
    expect(ActivityLog::latest('id')->first()->new_values)->toHaveKeys(['items', 'goods_total', 'date'])->not->toHaveKey('units');

    correctDocument(CorrectPartsPurchase::class, $purchase, null);
    expect(stockOf($this->mobil))->toBe(['0.000', '0.00'])->and($purchase->fresh()->isCancelled())->toBeTrue()->and(balanceOf(AccountCode::PartsStock))->toBe('0.00');

    app(BuyParts::class)->handle((string) Str::uuid(), $right);
    expect(bookBalances())->toBe($books)->and(stockOf($this->mobil))->toBe($stock);
});

it('is corrected on its page, also when a product was switched off since', function () {
    $purchase = buyParts([partRow($this->mobil, '10', '5000')], ['paid_now' => '1000']);
    $this->mobil->update(['is_active' => false]);

    Livewire::test(EditPartsPurchasePage::class, ['purchase' => $purchase])->assertSet('form.items.0.qty', '10')->assertSet('form.paid_now', '1000.00')
        ->set('form.items.0.qty', '8')->set('form.reason', 'ভুল')->call('previewChange')->assertHasNoErrors()->confirmPreviewNow()->assertHasNoErrors();
    expect(stockOf($this->mobil))->toBe(['8.000', '5000.00']);
    $this->get($purchase->correctionUrl())->assertOk();
    $this->get(route('people.suppliers.show', $purchase->supplier))->assertOk()->assertSee(route('parts.purchases.edit', $purchase));
});

it('keeps CNG and parts purchases on their own pages', function () {
    $parts = buyParts([partRow($this->mobil, '1', '100')]);
    $cng = buyCng([cngRow()]);

    $this->get(route('cng.purchases.edit', $parts))->assertNotFound();
    $this->get(route('parts.purchases.edit', $cng))->assertNotFound();
    expect(fn () => correctDocument(CorrectPurchase::class, $parts, null))->toThrow(ModelNotFoundException::class)
        ->and(fn () => correctDocument(CorrectPartsPurchase::class, $cng, null))->toThrow(ModelNotFoundException::class);
});

it('is for the owner only', function () {
    $purchase = buyParts([partRow($this->mobil, '1', '100')]);
    $this->actingAs(User::factory()->create());

    $this->get(route('parts.buy'))->assertForbidden();
    $this->get(route('parts.purchases.edit', $purchase))->assertForbidden();
    expect(fn () => buyParts([partRow($this->mobil, '1', '100')], ['supplier_id' => $purchase->supplier_id]))->toThrow(AuthorizationException::class);
});

it('saves the new selling price with the purchase', function () {
    $this->mobil->update(['sale_price' => '480']);
    buyParts([partRow($this->mobil, '10', '4000')], ['sale_price' => '500']);
    $log = ActivityLog::query()->whereMorphedTo('subject', $this->mobil)->latest('id')->first();

    expect($this->mobil->refresh()->sale_price)->toBe('500.00')
        ->and(preg_replace('/\.00$/', '', $log->old_values['sale_price']))->toBe('480')
        ->and(preg_replace('/\.00$/', '', $log->new_values['sale_price']))->toBe('500');
});

it('keeps a price that was changed meanwhile', function () {
    $this->mobil->update(['sale_price' => '490']);
    buyParts([partRow($this->mobil, '10', '4000')]);

    expect($this->mobil->refresh()->sale_price)->toBe('490.00')
        ->and(ActivityLog::query()->whereMorphedTo('subject', $this->mobil)->count())->toBe(0);
});

it('saves neither the purchase nor the price when one fails', function () {
    $this->mobil->update(['sale_price' => '480']);

    expect(fn () => buyParts([partRow($this->mobil, '1', '2000000')], ['paid_now' => '2000000', 'sale_price' => '500'], acceptBelowZero: false))->toThrow(BelowZeroException::class)
        ->and($this->mobil->refresh()->sale_price)->toBe('480.00')->and(Purchase::count())->toBe(0);
});

it('refuses a wrong selling price, or one price for two products', function (string $price, int $rows) {
    $items = array_slice([partRow($this->mobil, '1', '10'), partRow($this->shoe, '1', '10')], 0, $rows);

    try {
        buyParts($items, ['sale_price' => $price]);
        $this->fail('It was saved.');
    } catch (ValidationException $exception) {
        expect($exception->errors())->toHaveKey('sale_price')->and(Purchase::count())->toBe(0);
    }
})->with([['0', 1], ['abc', 1], ['500', 2]]);

it('leaves earlier bills and the new price alone when the purchase is deleted', function () {
    $this->mobil->update(['sale_price' => '480']);
    buyParts([partRow($this->mobil, '10', '4000')]);
    $sale = sellParts([saleRow($this->mobil, '1', '480')], ['paid_now' => '480']);
    $purchase = buyParts([partRow($this->mobil, '20', '8600')], ['sale_price' => '500']);
    correctDocument(CorrectPartsPurchase::class, $purchase, null);

    expect($sale->items()->first()->unit_price)->toBe('480.00')->and($this->mobil->refresh()->sale_price)->toBe('500.00');
});
