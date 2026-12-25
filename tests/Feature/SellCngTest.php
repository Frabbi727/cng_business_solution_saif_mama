<?php

use App\Actions\Cng\SellCng;
use App\Actions\Money\CloseDay;
use App\Enums\AccountCode;
use App\Enums\ContractStatus;
use App\Enums\InterestMode;
use App\Enums\LogAction;
use App\Enums\UnitStatus;
use App\Exceptions\BelowCostException;
use App\Livewire\Cng\ContractPage;
use App\Livewire\Cng\ContractsPage;
use App\Livewire\Cng\SellPage;
use App\Models\ActivityLog;
use App\Models\Contract;
use App\Models\Customer;
use App\Models\MoneyAccount;
use App\Models\Operation;
use App\Models\ShopSetting;
use App\Models\User;
use App\Services\AccountsChecker;
use App\Services\ContractCalculator;
use App\Services\LedgerService;
use Carbon\CarbonImmutable;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-20 11:00', 'Asia/Dhaka'));
    $this->owner = User::factory()->owner()->create();
    $this->salesman = User::factory()->create();
    $this->actingAs($this->owner);
    $this->cash = MoneyAccount::query()->orderBy('id')->firstOrFail();
    recordMoney('owner_in', '1000000', ['date' => '2026-12-01']);
    ShopSetting::current()->update(['interest_rate' => '10', 'interest_mode' => InterestMode::PerYear]);
    $this->unit = buyCng([cngRow(['price' => '440000', 'carrying' => '10000'])], ['paid_now' => '300000'])->units->sole();
});

afterEach(fn () => expect(app(AccountsChecker::class)->run())->toBe([]));

it('sells a CNG on kisti (golden step 3)', function () {
    $contract = sellCng($this->unit);
    $calculator = app(ContractCalculator::class);

    expect($contract)->contract_no->toBe('K-00001')->principal->toBe('300000.00')->interest_total->toBe('30000.00')->unit_cost->toBe('450000.00')->status->toBe(ContractStatus::Active)
        ->and($calculator->due($contract))->toBe('330000.00')->and($calculator->interestRemaining($contract))->toBe('30000.00')
        ->and(array_unique(array_column($calculator->schedule($contract), 'amount')))->toBe(['27500.00'])->and($calculator->schedule($contract))->toHaveCount(12)
        ->and($this->cash->balance())->toBe('890000.00')->and($this->unit->fresh()->status)->toBe(UnitStatus::Sold)
        ->and(app(LedgerService::class)->customerBalance($contract->customer))->toBe('330000.00')
        ->and(balanceOf(AccountCode::CngStock))->toBe('0.00')->and(balanceOf(AccountCode::CngCost))->toBe('450000.00');
});

it('closes a cash sale at once, without kisti', function () {
    $contract = sellCng($this->unit, ['down_payment' => '500000']);

    expect($contract)->status->toBe(ContractStatus::Closed)->interest_total->toBe('0.00')->tenure_months->toBe(0)->first_due_date->toBeNull()
        ->and($contract->closed_at->toDateString())->toBe('2026-12-20')->and($contract->installments)->toHaveCount(0);
});

it('takes the discount from the price before kisti', function (string $type, string $value, string $discount, string $principal) {
    $contract = sellCng($this->unit, ['discount_type' => $type, 'discount_value' => $value]);

    expect($contract)->discount_amount->toBe($discount)->principal->toBe($principal)
        ->and(balanceOf(AccountCode::DiscountGiven))->toBe('-'.$discount)->and(balanceOf(AccountCode::CngSales))->toBe('500000.00');
})->with([['flat', '20000', '20000.00', '280000.00'], ['percent', '5', '25000.00', '275000.00']]);

it('refuses wrong sales', function (array $data, string $field) {
    Livewire::test(SellPage::class)->set('form', saleForm($this->unit, $data))->call('save')->assertHasErrors("form.{$field}");
    expect(Contract::count())->toBe(0);
})->with([
    'no CNG' => [['cng_unit_id' => ''], 'cng_unit_id'],
    'no customer' => [['customer_id' => ''], 'customer_id'],
    'no price' => [['sale_price' => ''], 'sale_price'],
    'down above the price' => [['down_payment' => '500001'], 'down_payment'],
    'down above the price after discount' => [['down_payment' => '490001', 'discount_type' => 'flat', 'discount_value' => '10000'], 'down_payment'],
    'discount above the price' => [['discount_type' => 'flat', 'discount_value' => '500001'], 'discount_value'],
    'discount above 100 percent' => [['discount_type' => 'percent', 'discount_value' => '101'], 'discount_value'],
    'no months' => [['months' => '0'], 'months'],
    'too many months' => [['months' => '121'], 'months'],
    'half a month' => [['months' => '1.5'], 'months'],
    'first kisti before the sale' => [['first_due_date' => '2026-12-19'], 'first_due_date'],
    'first kisti after 12 months' => [['first_due_date' => '2027-12-21'], 'first_due_date'],
    'before the purchase' => [['date' => '2026-12-01'], 'date'],
    'in the future' => [['date' => '2026-12-21'], 'date'],
    'wrong interest' => [['interest_total' => 'x'], 'interest_total'],
]);

it('lets the first kisti fall in any month up to a year later', function (string $first, string $second) {
    $rows = app(ContractCalculator::class)->schedule(sellCng($this->unit, ['first_due_date' => $first]));
    expect($rows[0]['due_date'])->toBe($first)->and($rows[1]['due_date'])->toBe($second);
})->with([['2026-12-20', '2027-01-20'], ['2026-12-31', '2027-01-31'], ['2027-01-31', '2027-02-28'], ['2027-12-20', '2028-01-20']]);

it('fills the first kisti with two buttons, and it can be typed over', function () {
    Livewire::test(SellPage::class)->assertSet('form.first_due_date', '2027-01-20')
        ->call('firstKistiThisMonth')->assertSet('form.first_due_date', '2026-12-31')
        ->call('firstKistiNextMonth')->assertSet('form.first_due_date', '2027-01-20')
        ->set('form.first_due_date', '2027-03-05')->assertSet('form.first_due_date', '2027-03-05');
});

it('lets the owner type any interest, and uses the rate when it is empty', function (array $data, string $interest, InterestMode $mode) {
    expect(sellCng($this->unit, $data))->interest_total->toBe($interest)->interest_mode->toBe($mode);
})->with([
    [['interest_total' => ''], '30000.00', InterestMode::PerYear],
    [['interest_total' => '', 'interest_rate' => '20', 'months' => '6'], '30000.00', InterestMode::PerYear],
    [['interest_total' => '12345'], '12345.00', InterestMode::Manual],
    [['interest_total' => '0'], '0.00', InterestMode::Manual],
]);

it('works out the interest itself for a salesman', function () {
    $this->actingAs($this->salesman);
    expect(sellCng($this->unit, ['interest_total' => '1', 'interest_rate' => '0']))->interest_total->toBe('30000.00')->interest_rate->toBe('10.00');
});

it('leaves a kisti sale to the owner when interest is always typed by hand', function () {
    ShopSetting::current()->update(['interest_mode' => InterestMode::Manual]);
    $this->actingAs($this->salesman);
    expect(fn () => sellCng($this->unit))->toThrow(ValidationException::class);
    sellCng($this->unit, ['down_payment' => '500000']);
});

it('refuses a salesman below cost, logs it, and shows no cost', function (array $data) {
    $this->actingAs($this->salesman);
    $page = Livewire::test(SellPage::class)->set('form', saleForm($this->unit, $data))->call('save')
        ->assertHasErrors('form.sale_price')->assertSee(__('cng.price_too_low'));

    expect($page->html().json_encode($page->snapshot))->not->toContain('450000')->not->toContain('4,50,000')
        ->and(ActivityLog::latest('id')->first())->action->toBe(LogAction::AccessRefused)->user_id->toBe($this->salesman->id);

    $before = ActivityLog::count();
    expect(fn () => sellCng($this->unit, $data))->toThrow(ValidationException::class)
        ->and(Contract::count())->toBe(0)->and(ActivityLog::count())->toBe($before + 1);
})->with([
    'price' => [['sale_price' => '449999']],
    'flat discount' => [['discount_type' => 'flat', 'discount_value' => '50001']],
    'percentage' => [['discount_type' => 'percent', 'discount_value' => '10.01']],
]);

it('lets a salesman sell exactly at cost', function () {
    $this->actingAs($this->salesman);
    expect(sellCng($this->unit, ['sale_price' => '450000'])->created_by)->toBe($this->salesman->id);
});

it('asks the owner before a sale below cost', function () {
    expect(fn () => sellCng($this->unit, ['sale_price' => '449999'], acceptBelowCost: false))->toThrow(BelowCostException::class);

    $page = Livewire::test(SellPage::class)->set('form', saleForm($this->unit, ['sale_price' => '440000']))->call('save');
    expect($page->get('confirmReview')['warnings'])->toBe([__('cng.below_cost_by', ['amount' => '৳10,000'])]);
    $page->confirmNow()->assertHasNoErrors()->assertRedirect(route('cng.contracts.show', Contract::sole()));
    expect(Contract::sole()->isBelowCost())->toBeTrue();
});

it('sells one CNG only once', function () {
    sellCng($this->unit);
    expect(fn () => sellCng($this->unit))->toThrow(ValidationException::class)->and(Contract::count())->toBe(1);
});

it('saves a double tap once', function () {
    $id = (string) Str::uuid();
    $form = saleForm($this->unit);
    app(SellCng::class)->handle($id, $form);
    app(SellCng::class)->handle($id, $form);
    expect(Contract::count())->toBe(1);
});

it('adds a new customer inside the sale, or neither', function () {
    $this->actingAs($this->salesman);
    $new = ['name' => 'Karim', 'phone' => '01811000002', 'nid' => '9999999999', 'address' => '', 'guarantor_name' => '', 'guarantor_phone' => ''];

    Livewire::test(SellPage::class)->set('form', saleForm($this->unit, ['customer_id' => '', 'new_customer' => [...$new, 'nid' => '1']]))->call('save')->assertHasErrors('form.new_customer.nid');
    expect(fn () => sellCng($this->unit, ['customer_id' => '', 'new_customer' => $new, 'sale_price' => '1']))->toThrow(ValidationException::class)->and(Customer::count())->toBe(0);

    Livewire::test(SellPage::class)->set('form', saleForm($this->unit, ['customer_id' => '', 'new_customer' => $new]))->call('save')->confirmNow()->assertHasNoErrors();
    expect(Contract::sole()->customer->name)->toBe('Karim')->and(ActivityLog::where('subject_type', 'customer')->sole()->operation_id)->toBe(Operation::latest('id')->first()->id);
});

it('asks when the phone of the new customer is already there', function () {
    Customer::factory()->create(['name' => 'Rahim', 'phone' => '01811000002']);
    $new = ['name' => 'Karim', 'phone' => '01811000002', 'nid' => '9999999999', 'address' => '', 'guarantor_name' => '', 'guarantor_phone' => ''];
    $page = Livewire::test(SellPage::class)->set('form', saleForm($this->unit, ['customer_id' => '', 'new_customer' => $new]))->call('save');

    expect($page->get('confirmReview')['warnings'][0])->toContain('Rahim');
    $page->confirmNow()->assertHasNoErrors();
    expect(Contract::count())->toBe(1);
});

it('lets a salesman sell only today, while the day is open', function () {
    $this->actingAs($this->salesman);
    expect(fn () => sellCng($this->unit, ['date' => '2026-12-19']))->toThrow(ValidationException::class);

    $this->actingAs($this->owner);
    app(CloseDay::class)->handle((string) Str::uuid(), (int) Operation::max('id'), '2026-12-20', [$this->cash->id => $this->cash->balance()]);
    $this->actingAs($this->salesman);
    expect(fn () => sellCng($this->unit))->toThrow(ValidationException::class);

    $this->actingAs($this->owner);
    expect(sellCng($this->unit))->toBeInstanceOf(Contract::class);
});

it('shows the sums while typing', function () {
    Livewire::test(SellPage::class)->set('form', saleForm($this->unit, ['interest_total' => '']))->assertSee('৳3,30,000')->assertSee('৳27,500')
        ->set('form.months', '6')->assertSee('৳3,15,000')->assertSee('৳52,500')
        ->set('form.down_payment', '500000')->assertDontSee(__('cng.monthly_kisti'));
});

it('finds and chooses a CNG in stock and a customer', function () {
    $sold = buyCng([cngRow(['chassis_no' => 'SOLD77'])])->units->sole();
    sellCng($sold, ['sale_price' => '2000', 'down_payment' => '2000']);
    $customer = Customer::factory()->create(['name' => 'Karim']);

    Livewire::test(SellPage::class)->set('unitSearch', $this->unit->chassis_no)->assertSee($this->unit->engine_no)->set('unitSearch', 'SOLD77')->assertDontSee($sold->engine_no)
        ->call('chooseUnit', $this->unit->id)->assertSet('form.cng_unit_id', (string) $this->unit->id)
        ->set('customerSearch', 'kari')->assertSee('Karim')->call('chooseCustomer', $customer->id)->assertSet('form.customer_id', (string) $customer->id);
});

it('shows contracts to a salesman without cost or profit', function () {
    $contract = sellCng($this->unit);
    Livewire::test(ContractPage::class, ['contract' => $contract])->assertSee('৳4,50,000')->assertSee('৳50,000');
    $this->actingAs($this->salesman);

    foreach ([route('cng.contracts'), route('cng.contracts.show', $contract), route('cng.stock.show', $this->unit), route('people.customers.show', $contract->customer)] as $address) {
        expect($this->get($address)->assertOk()->assertSee('K-00001')->getContent())->not->toContain('4,50,000')->not->toContain('450000');
    }
});

it('finds contracts by number, customer and chassis', function (string $kind) {
    $contract = sellCng($this->unit);
    $other = sellCng(buyCng([cngRow()])->units->sole(), ['sale_price' => '3000', 'down_payment' => '0', 'interest_total' => '0']);
    $search = ['number' => 'k-00001', 'customer' => $contract->customer->phone, 'chassis' => $this->unit->chassis_no.' '][$kind];

    Livewire::test(ContractsPage::class)->set('search', $search)->assertSee('K-00001')->assertDontSee('K-00002');
})->with(['number', 'customer', 'chassis']);

it('sells while the settings have no interest rate yet', function () {
    ShopSetting::current()->update(['interest_rate' => null]);
    $form = ['interest_rate' => '', 'sale_price' => '2000'];
    $units = oldPurchase([cngRow(), cngRow(), cngRow()])->units;

    expect(sellCng($units[0], [...$form, 'down_payment' => '2000', 'interest_total' => ''])->interest_total)->toBe('0.00')
        ->and(sellCng($units[1], [...$form, 'down_payment' => '500', 'interest_total' => '100'])->interest_total)->toBe('100.00');

    $this->actingAs(User::factory()->create());
    Livewire::test(SellPage::class)->call('chooseUnit', $units[2]->id)->call('chooseCustomer', Customer::factory()->create()->id)
        ->set('form.sale_price', '2000')->set('form.down_payment', '500')->call('save')->assertSee(__('cng.rate_missing'));
});
