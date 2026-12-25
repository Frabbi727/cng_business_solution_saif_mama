<?php

use App\Actions\Parts\BuyParts;
use App\Enums\AccountCode;
use App\Enums\Division;
use App\Livewire\Parts\CountPage;
use App\Livewire\Parts\CountsPage;
use App\Models\JournalLine;
use App\Models\Part;
use App\Models\PartAdjustment;
use App\Models\User;
use App\Services\AccountsChecker;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-20 11:00', 'Asia/Dhaka'));
    $this->actingAs($this->owner = User::factory()->owner()->create());
    $this->mobil = Part::factory()->create(['name' => 'Mobil 4T']);
    $this->purchase = buyParts([partRow($this->mobil, '100', '50000')]);
});

afterEach(fn () => expect(app(AccountsChecker::class)->run())->toBe([]));

it('takes missing and damaged stock out as a parts loss', function (string $reason, string $qty) {
    $adjustment = adjustStock($this->mobil, $reason, $qty);
    expect($adjustment)->qty_change->toBe('-3.000')->value_change->toBe('-1500.00')
        ->and($this->mobil->fresh())->qty_on_hand->toBe('97.000')->stock_value->toBe('48500.00')
        ->and(balanceOf(AccountCode::StockLoss))->toBe('1500.00')->and(balanceOf(AccountCode::PartsStock))->toBe('48500.00')
        ->and(JournalLine::query()->whereHas('entry', fn ($entry) => $entry->where('source_type', 'part_adjustment'))->pluck('division')->unique()->all())->toBe([Division::Parts]);
})->with([['count', '97'], ['damage', '3']]);

it('adds stock that was found, at the average cost', function () {
    expect(adjustStock($this->mobil, 'count', '102'))->qty_change->toBe('2.000')->value_change->toBe('1000.00')->and(balanceOf(AccountCode::StockLoss))->toBe('-1000.00');
});

it('counts nothing left', function () {
    adjustStock($this->mobil, 'count', '0');
    expect($this->mobil->fresh())->qty_on_hand->toBe('0.000')->stock_value->toBe('0.00');
});

it('keeps the counted quantity when a missed purchase is entered later', function () {
    $count = adjustStock($this->mobil, 'count', '97');
    $damage = adjustStock($this->mobil, 'damage', '1');
    app(BuyParts::class)->handle((string) Str::uuid(), partsPurchaseForm([partRow($this->mobil, '10', '5000')], ['date' => '2026-12-19', 'supplier_id' => $this->purchase->supplier_id]));

    expect($count->fresh())->qty_change->toBe('-13.000')->value_change->toBe('-6500.00')->and($damage->fresh()->qty_change)->toBe('-1.000')
        ->and($this->mobil->fresh()->qty_on_hand)->toBe('96.000')->and(balanceOf(AccountCode::StockLoss))->toBe('7000.00');
});

it('refuses wrong counts and damage', function (string $reason, string $qty, string $date) {
    expect(fn () => adjustStock($this->mobil, $reason, $qty, ['date' => $date]))->toThrow(ValidationException::class)->and(PartAdjustment::count())->toBe(0);
})->with([['count', 'x', '2026-12-20'], ['count', '-1', '2026-12-20'], ['damage', '0', '2026-12-20'], ['damage', '100.001', '2026-12-20'], ['stolen', '1', '2026-12-20'], ['count', '1', '2026-12-21'], ['damage', '1', '2026-11-01']]);

it('is entered on the page and listed there', function () {
    $page = Livewire::test(CountPage::class)->set('partSearch', 'mobil')->call('addPart', $this->mobil->id)->set('form.qty', '97')->call('save')->assertHasNoErrors();
    expect($page->get('confirmMessage'))->toContain('100')->toContain('97');
    $page->confirmNow()->assertHasNoErrors()->assertRedirect(route('parts.count'));
    Livewire::test(CountsPage::class)->assertSee('৳1,500')->assertSee('Mobil 4T');
    Livewire::test(CountPage::class, ['part' => (string) $this->mobil->id])->assertSet('form.part_id', (string) $this->mobil->id);
});

it('is only for the owner', function () {
    $this->actingAs(User::factory()->create());
    $this->get(route('parts.count'))->assertForbidden();
    expect(fn () => adjustStock($this->mobil, 'count', '1'))->toThrow(AuthorizationException::class);
});
