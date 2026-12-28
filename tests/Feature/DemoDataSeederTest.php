<?php

use App\Livewire\Parts\SellPage;
use App\Models\Contract;
use App\Models\JournalEntry;
use App\Models\Part;
use App\Models\User;
use App\Services\AccountsChecker;
use Carbon\CarbonImmutable;
use Database\Seeders\DemoDataSeeder;
use Database\Seeders\StartingListsSeeder;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;

beforeEach(function () {
    $this->owner = User::factory()->owner()->create();
    $this->seed(StartingListsSeeder::class);
});

it('fills every part of the shop with books that balance, on any day of the month', function (string $today) {
    $this->travelTo(CarbonImmutable::parse($today, 'Asia/Dhaka'));
    $this->seed(DemoDataSeeder::class);

    foreach (['customers', 'suppliers', 'staff', 'parts', 'purchases', 'part_sales', 'part_returns', 'part_adjustments', 'part_sale_waivers', 'held_carts', 'cng_units', 'cng_unit_costs', 'contracts',
        'contract_adjustments', 'contract_reschedules', 'contract_returns', 'customer_payments', 'supplier_payments', 'supplier_returns', 'part_sale_charges', 'expenses', 'expense_payments', 'recurring_expenses', 'staff_advances', 'borrowers', 'lendings', 'lending_collections', 'loans', 'loan_plans', 'loan_entries', 'money_entries', 'day_closes'] as $table) {
        expect(DB::table($table)->count())->toBeGreaterThan(0, $table);
    }

    expect(app(AccountsChecker::class)->run())->toBe([])
        ->and(JournalEntry::query()->max('date'))->toStartWith(substr($today, 0, 10))
        ->and(DB::table('part_sales')->where('date', substr($today, 0, 10))->exists())->toBeTrue()
        ->and(DB::table('day_closes')->where('date', substr($today, 0, 10))->exists())->toBeFalse()
        ->and(Contract::query()->pluck('status')->unique()->count())->toBeGreaterThan(2)
        ->and(Part::query()->where('qty_on_hand', 0)->exists())->toBeTrue()
        ->and(now()->toDateString())->toBe(substr($today, 0, 10));

    $this->actingAs($this->owner);
    Livewire::test(SellPage::class)->assertSee('Shell Helix');
})->with(['2026-12-25 11:00', '2026-03-01 00:30', '2027-01-31 23:50']);

it('adds nothing to a shop that already has entries', function () {
    $this->seed(DemoDataSeeder::class);
    $entries = JournalEntry::count();
    $this->seed(DemoDataSeeder::class);

    expect(JournalEntry::count())->toBe($entries);
});

it('never runs on the live shop', function () {
    app()->detectEnvironment(fn (): string => 'production');
    $this->artisan('db:seed', ['--class' => DemoDataSeeder::class, '--force' => true]);

    expect(JournalEntry::count())->toBe(0)->and(Part::count())->toBe(0);
});
