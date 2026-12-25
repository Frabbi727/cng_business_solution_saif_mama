<?php

use App\Actions\Cng\SettleContract;
use App\Actions\Expenses\CorrectExpense;
use App\Livewire\Reports\ProfitPage;
use App\Models\Customer;
use App\Models\Part;
use App\Models\User;
use App\Services\ReportService;
use Carbon\CarbonImmutable;
use Livewire\Livewire;

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-20 11:00', 'Asia/Dhaka'));
    $this->actingAs(User::factory()->owner()->create());
    recordMoney('owner_in', '1000000', ['date' => '2026-11-01']);
    $this->profit = fn (string $from = '2026-12-01', string $to = '2026-12-31'): array => app(ReportService::class)->profit(CarbonImmutable::parse($from), CarbonImmutable::parse($to));
});

it('shows the profit of the worked example', function () {
    $contract = sellCng(buyCng([cngRow(['price' => '440000'])], ['paid_now' => '300000', 'extra_cost' => '10000'])->units->sole());
    receiveKisti($contract, '27500');
    changeContract(SettleContract::class, $contract, ['received' => '282500']);
    $mobil = Part::factory()->create();
    buyParts([partRow($mobil, '100', '50000')], ['paid_now' => '50000']);
    sellParts([saleRow($mobil, '40', '650')], ['customer_id' => (string) Customer::factory()->create()->id, 'paid_now' => '20000']);
    recordExpense('31000');

    $profit = ($this->profit)();
    expect($profit['cng']['total'])->toBe('60000.00')->and($profit['parts']['total'])->toBe('6000.00')->and($profit['common']['total'])->toBe('-31000.00')->and($profit['total'])->toBe('35000.00')
        ->and(collect($profit['parts']['rows'])->pluck('amount', 'code')->all())->toBe(['4010' => '26000.00', '5010' => '-20000.00']);
    Livewire::test(ProfitPage::class)->assertSeeInOrder(['৳60,000', '৳6,000', '৳31,000', '৳35,000'])->assertSee('দোকান ভাড়া');
});

it('counts first and last day, and puts an expense under its own division and month', function () {
    recordExpense('100', ['period' => '2026-11']);
    recordExpense('200', ['division' => 'cng']);
    recordExpense('300', ['division' => 'parts']);
    expect(($this->profit)('2026-11-30', '2026-11-30')['total'])->toBe('-100.00')
        ->and(($this->profit)('2026-12-20', '2026-12-20')['total'])->toBe('-500.00')->and(($this->profit)('2026-12-21', '2026-12-31')['total'])->toBe('0.00')
        ->and(($this->profit)()['cng']['total'])->toBe('-200.00')->and(($this->profit)()['parts']['total'])->toBe('-300.00');
});

it('leaves out what was deleted, and money the owner took', function () {
    correctDocument(CorrectExpense::class, recordExpense('100'), null);
    recordMoney('owner_out', '5000', ['date' => '2026-12-20']);
    expect(($this->profit)()['total'])->toBe('0.00')->and(($this->profit)()['common']['rows'])->toBe([]);
});

it('lists each month of a longer time, adding up to the total', function () {
    recordExpense('100', ['period' => '2026-11']);
    recordExpense('200');
    $months = app(ReportService::class)->profitByMonth(CarbonImmutable::parse('2026-01-01'), CarbonImmutable::parse('2026-12-31'));
    expect($months)->toBe(['2026-12' => '-200.00', '2026-11' => '-100.00']);
    Livewire::test(ProfitPage::class)->assertDontSee(__('reports.by_month'))->set('preset', 'this_year')->assertSee(__('reports.by_month'))->assertSee('12/2026')->assertSee('৳200')->assertSee('11/2026')->assertSee('৳100');
});

it('shows nothing for wrong dates', function () {
    recordExpense('200');
    Livewire::test(ProfitPage::class)->set('from', '2026-12-20')->set('to', '2026-12-01')->assertSee(__('filters.start_after_end'))->assertDontSee('৳200');
});

it('is only for the owner', function () {
    $this->actingAs(User::factory()->create());
    $this->get(route('reports.profit'))->assertForbidden();
    Livewire::test(ProfitPage::class)->assertForbidden();
});

it('shows sales, discount and what is left apart', function () {
    $mobil = Part::factory()->create();
    buyParts([partRow($mobil, '10', '1000')]);
    sellParts([saleRow($mobil, '4', '650')], ['customer_id' => (string) Customer::factory()->create()->id, 'discount_type' => 'flat', 'discount_value' => '100', 'paid_now' => '2500']);
    Livewire::test(ProfitPage::class)->assertSeeInOrder([__('accounts.4010'), '৳2,600', __('accounts.4090'), '৳100', __('reports.net_sales'), '৳2,500']);
});
