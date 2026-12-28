<?php

use App\Actions\Money\CloseDay;
use App\Actions\Parts\CorrectPartSale;
use App\Enums\HomePeriod;
use App\Livewire\Home;
use App\Models\Customer;
use App\Models\MoneyAccount;
use App\Models\Operation;
use App\Models\Part;
use App\Models\Supplier;
use App\Models\User;
use App\Services\ReportService;
use App\Support\Money;
use Carbon\CarbonImmutable;
use Illuminate\Support\Str;
use Livewire\Livewire;

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-20 11:00', 'Asia/Dhaka'));
    $this->actingAs($this->owner = User::factory()->owner()->create());
});

it('shows the owner the real profit of this month and what the shop costs a day', function () {
    recordExpense('31000');
    recordExpense('3100', ['division' => 'cng']);
    recordExpense('700', ['period' => '2026-11']);
    recordMoney('other_income', '100', ['date' => '2026-12-20']);
    Livewire::test(Home::class)->assertDontSee(__('home.month_profit'));
    Livewire::withQueryParams(['period' => 'month'])->test(Home::class)->assertSeeInOrder([__('home.month_profit'), '৳34,000', __('home.daily_cost'), '৳1,000'])->assertSee(route('reports.profit'));
});

it('has the six big buttons for the owner', function () {
    $page = Livewire::test(Home::class)->assertSeeInOrder([__('home.bought'), __('home.sold'), __('home.got'), __('home.gave'), __('menu.expenses'), __('home.owner_took')]);
    foreach (['cng.buy', 'parts.buy', 'cng.sell', 'parts.sell', 'money.receive', 'money.pay', 'expenses.new', 'money.owner'] as $route) {
        $page->assertSee('href="'.route($route).'"', false);
    }
});

it('shows a salesman no profit, and only pages they can open', function () {
    recordExpense('31000');
    $this->actingAs(User::factory()->create());
    Livewire::test(Home::class)->assertDontSee(__('home.month_profit'))->assertDontSee(__('home.daily_cost'))->assertDontSee('31,000')
        ->assertDontSee('href="'.route('cng.buy').'"', false)->assertDontSee('href="'.route('money.owner').'"', false)
        ->assertSee('href="'.route('parts.sell').'"', false);
});

it('leaves a cash count difference out of the daily shop cost, but not out of the profit', function () {
    recordMoney('owner_in', '50000', ['date' => '2026-12-01']);
    recordExpense('31000');
    $cash = MoneyAccount::sole();
    app(CloseDay::class)->handle((string) Str::uuid(), (int) Operation::max('id'), '2026-12-20', [$cash->id => Money::add($cash->balance(), '6200')], true);
    expect(app(ReportService::class)->monthSummary(CarbonImmutable::parse('2026-12-01')))->toBe(['profit' => '-24800.00', 'daily_cost' => '1000.00']);
});

it('compares the same number of days', function (HomePeriod $period, string $today, array $days, array $before) {
    $this->travelTo(CarbonImmutable::parse($today, 'Asia/Dhaka'));
    $text = fn (array $range): array => array_map(fn (CarbonImmutable $day): string => $day->toDateString(), $range);

    expect($text($period->days()))->toBe($days)->and($text($period->before()))->toBe($before);
})->with([
    'today' => [HomePeriod::Today, '2026-12-01', ['2026-12-01', '2026-12-01'], ['2026-11-30', '2026-11-30']],
    'month' => [HomePeriod::Month, '2026-12-20', ['2026-12-01', '2026-12-20'], ['2026-11-01', '2026-11-20']],
    'after a shorter month' => [HomePeriod::Month, '2026-03-31', ['2026-03-01', '2026-03-31'], ['2026-02-01', '2026-02-28']],
    'year' => [HomePeriod::Year, '2026-12-20', ['2026-01-01', '2026-12-20'], ['2025-01-01', '2025-12-20']],
    'leap day' => [HomePeriod::Year, '2028-02-29', ['2028-01-01', '2028-02-29'], ['2027-01-01', '2027-02-28']],
]);

/** Two Mobil products, a CNG, two customers and two suppliers, in November and December. */
function busyShop(): array
{
    recordMoney('owner_in', '1000000', ['date' => '2026-11-01']);
    [$oil, $grease] = [Part::factory()->create(['name' => 'Gold Oil', 'min_stock' => '0']), Part::factory()->create(['name' => 'Blue Grease', 'min_stock' => '0'])];
    [$rahim, $karim] = [Customer::factory()->create(['name' => 'Rahim']), Customer::factory()->create(['name' => 'Karim'])];
    [$big, $small] = [Supplier::factory()->create(['name' => 'Big Lubricants']), Supplier::factory()->create(['name' => 'Small Traders'])];
    buyParts([partRow($oil, '100', '10000')], ['date' => '2026-11-02', 'supplier_id' => $big->id]);
    buyParts([partRow($grease, '100', '5000')], ['date' => '2026-12-02', 'supplier_id' => $small->id]);
    buyParts([partRow($oil, '100', '10000')], ['date' => '2026-12-03', 'supplier_id' => $big->id]);
    sellParts([saleRow($oil, '10', '200')], ['date' => '2026-11-10', 'paid_now' => '2000']);
    sellParts([saleRow($oil, '10', '200')], ['date' => '2026-11-25', 'paid_now' => '2000']);
    sellParts([saleRow($oil, '15', '200'), saleRow($grease, '10', '90')], ['date' => '2026-12-10', 'customer_id' => (string) $rahim->id, 'paid_now' => '900']);
    sellParts([saleRow($grease, '5', '100')], ['date' => '2026-12-20', 'customer_id' => (string) $karim->id, 'paid_now' => '500']);

    return compact('oil', 'grease', 'rahim', 'karim', 'big', 'small');
}

it('adds up a period from the books', function () {
    busyShop();
    recordExpense('300');
    addMoneyAccount();
    recordMoney('transfer', '1000', ['to_money_account_id' => MoneyAccount::query()->orderByDesc('id')->value('id')]);
    $of = fn (string $from, string $to): array => app(ReportService::class)->totals(CarbonImmutable::parse($from), CarbonImmutable::parse($to));

    expect($of('2026-12-01', '2026-12-20'))->toBe(['sales' => '0.00', 'part_sales' => '4400.00', 'in' => '1400.00', 'out' => '300.00', 'expenses' => '300.00', 'profit' => '1850.00'])
        ->and($of('2026-11-01', '2026-11-20'))->toMatchArray(['part_sales' => '2000.00', 'profit' => '1000.00', 'expenses' => '0.00'])
        ->and($of('2020-01-01', '2020-01-31'))->toBe(array_fill_keys(['sales', 'part_sales', 'in', 'out', 'expenses', 'profit'], '0.00'));
});

it('shows a period beside the same days before', function () {
    busyShop();

    Livewire::test(Home::class)->assertSee('৳500')->assertDontSee('৳4,400')->assertDontSee(__('home.month_profit'))
        ->set('period', 'month')->assertSee('৳4,400')->assertSee('+120%')->assertSee('৳2,150')->assertSee('+115%')
        ->set('period', 'year')->assertSee('৳8,400')->assertSee(__('home.profit_by_month'))
        ->set('period', 'x')->assertSee('৳500')->assertDontSee('৳4,400');
});

it('lists the best products, customers and suppliers of the period', function () {
    ['oil' => $oil, 'grease' => $grease, 'rahim' => $rahim, 'big' => $big] = busyShop();
    correctDocument(CorrectPartSale::class, sellParts([saleRow($grease, '50', '100')], ['paid_now' => '5000']), null);
    $reports = app(ReportService::class);
    $days = [CarbonImmutable::parse('2026-12-01'), CarbonImmutable::parse('2026-12-20')];

    expect($reports->topProducts(...$days)->map(fn ($row) => [$row->part_id, $row->qty, $row->amount, $row->profit])->all())
        ->toBe([[$oil->id, '15.000', '3000.00', '1500.00'], [$grease->id, '15.000', '1400.00', '650.00']])
        ->and($reports->topCustomers(...$days)->map(fn ($row) => [$row->id, $row->amount])->first())->toBe([$rahim->id, '3900.00'])
        ->and($reports->topSuppliers(...$days)->map(fn ($row) => [$row->id, $row->amount])->first())->toBe([$big->id, '10000.00']);

    // Rahim still owes 3,000 of the 3,900. Big Lubricants is owed for both purchases, also the one before this month.
    Livewire::withQueryParams(['period' => 'month'])->test(Home::class)->assertSeeInOrder([$oil->name, $grease->name, 'Rahim', '৳3,900', 'Karim', 'Big Lubricants', '৳10,000', 'Small Traders'])->assertSee('৳3,000')->assertSee('৳20,000');
});

it('counts CNG and Mobil together for a customer', function () {
    ['rahim' => $rahim] = busyShop();
    sellCng(buyCng([cngRow()], ['date' => '2026-12-05'])->units->sole(), ['customer_id' => (string) $rahim->id, 'sale_price' => '8000', 'down_payment' => '8000']);

    expect(app(ReportService::class)->topCustomers(CarbonImmutable::parse('2026-12-01'), CarbonImmutable::parse('2026-12-20'))->first()->amount)->toBe('11900.00');
});

it('gives the chart a row for every day, also without sales', function () {
    busyShop();
    $days = app(ReportService::class)->salesByDay(CarbonImmutable::parse('2026-12-09'), CarbonImmutable::parse('2026-12-11'));

    expect($days)->toBe(['2026-12-09' => ['cng' => '0.00', 'parts' => '0.00'], '2026-12-10' => ['cng' => '0.00', 'parts' => '3900.00'], '2026-12-11' => ['cng' => '0.00', 'parts' => '0.00']]);
});

it('shows a new shop no error, and says there is nothing to do', function (string $period) {
    Livewire::test(Home::class)->set('period', $period)->assertOk()->assertSee(__('home.nothing_to_do'))->assertSee(__('home.no_sales_yet'));
})->with(['today', 'month', 'year']);

it('shows a month with a loss below the line', function () {
    recordExpense('31000');
    Livewire::test(Home::class)->set('period', 'year')->assertSee('-৳31,000')->assertSeeHtml('data-below');
});

it('shows a salesman no summary, whatever they ask for', function () {
    busyShop();
    $this->actingAs(User::factory()->create());

    Livewire::test(Home::class)->set('period', 'month')->assertDontSee('৳4,400')->assertDontSee('Big Lubricants')->assertDontSee('Rahim')->assertDontSee(__('home.right_now'));
});
