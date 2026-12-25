<?php

use App\Actions\Money\CloseDay;
use App\Livewire\Home;
use App\Models\MoneyAccount;
use App\Models\Operation;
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
    Livewire::test(Home::class)->assertSeeInOrder([__('home.month_profit'), '৳34,000', __('home.daily_cost'), '৳1,000'])->assertSee(route('reports.profit'));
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
