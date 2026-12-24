<?php

use App\Livewire\Cng\ContractsPage;
use App\Livewire\Home;
use App\Livewire\People\CustomerPage;
use App\Models\User;
use App\Services\AccountsChecker;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-20 11:00', 'Asia/Dhaka'));
    $this->actingAs(User::factory()->owner()->create());
    $this->contract = goldenSale();
    receiveKisti($this->contract, '27500');
});

it('finds each planted fault', function (string $sql, string $key) {
    expect(app(AccountsChecker::class)->run())->toBe([]);
    DB::statement($sql);
    expect(array_column(app(AccountsChecker::class)->run(), 'key'))->toContain($key);
})->with([
    'baki of a customer' => ['update customer_payments set amount = amount - 1', 'cng.check_baki_differs'],
    'interest left' => ['update customer_payments set interest_part = interest_part - 1', 'cng.check_interest_differs'],
    'stock' => ["update cng_units set status = 'in_stock'", 'cng.check_stock_differs'],
    'interest part' => ['update customer_payments set interest_part = interest_part - 1', 'cng.check_replay_differs'],
    'kisti' => ['update contract_installments set amount = amount + 1 where number = 3', 'cng.check_replay_differs'],
    'unit cost' => ['update cng_units set total_cost = total_cost + 1', 'cng.check_replay_differs'],
    'closed too early' => ["update contracts set status = 'closed'", 'cng.check_replay_differs'],
]);

it('checks at night, when nobody is logged in', function () {
    auth()->logout();
    $this->artisan('accounts:check')->assertSuccessful();
    DB::statement('update contract_installments set amount = amount + 1 where number = 3');
    $this->artisan('accounts:check')->assertFailed();
});

it('changes nothing while checking', function () {
    DB::statement('update contract_installments set amount = amount + 1 where number = 3');
    app(AccountsChecker::class)->run();
    expect(DB::table('contract_installments')->where('number', 3)->value('amount'))->toBe('27501.00');
});

it('shows the owner today, the baki and the kisti to collect', function () {
    sellCng(buyCng([cngRow(['price' => '9000'])])->units->sole(), ['sale_price' => '8000', 'down_payment' => '8000']);
    Livewire::test(Home::class)->assertSee('৳5,08,000')->assertSee('৳3,02,500')->assertSee(__('home.below_cost'))->assertSee('K-00002')->assertDontSee(__('home.kisti_to_collect'));

    $this->travelTo(CarbonImmutable::parse('2027-03-20 11:00', 'Asia/Dhaka'));
    Livewire::test(Home::class)->assertSee(__('home.kisti_to_collect'))->assertSee('K-00001')->assertSee('৳27,500')->assertSeeHtml('tel:'.$this->contract->customer->phone);
    Livewire::test(ContractsPage::class)->set('status', 'overdue')->assertSee('K-00001')->assertDontSee('K-00002');
});

it('shows a salesman only the kisti to collect', function () {
    $this->travelTo(CarbonImmutable::parse('2027-02-20 11:00', 'Asia/Dhaka'));
    $this->actingAs(User::factory()->create());
    Livewire::test(Home::class)->assertSee('K-00001')->assertDontSee(__('home.money_in'))->assertDontSee(__('home.below_cost'))->assertDontSee(__('people.total_baki'));
});

it('shows the full history of a customer', function () {
    Livewire::test(CustomerPage::class, ['customer' => $this->contract->customer])->assertSee('R-00001')->assertSee('K-00001')->assertSee('৳3,02,500');
});
