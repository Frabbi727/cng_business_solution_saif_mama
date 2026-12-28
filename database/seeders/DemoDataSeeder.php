<?php

namespace Database\Seeders;

use App\Actions\Cng\AddUnitCosts;
use App\Actions\Cng\BuyCng;
use App\Actions\Cng\ChargeLateFee;
use App\Actions\Cng\RescheduleContract;
use App\Actions\Cng\ReturnCng;
use App\Actions\Cng\SellCng;
use App\Actions\Cng\SettleContract;
use App\Actions\Customers\ReceivePayment;
use App\Actions\Expenses\GiveAdvance;
use App\Actions\Expenses\PayExpense;
use App\Actions\Expenses\PayRecurringExpense;
use App\Actions\Expenses\RecordExpense;
use App\Actions\Expenses\SaveRecurringExpense;
use App\Actions\Lending\LendMoney;
use App\Actions\Lending\ReceiveLending;
use App\Actions\Lists\SaveListItem;
use App\Actions\Loans\AddLoan;
use App\Actions\Loans\SaveLoanEntry;
use App\Actions\Money\CloseDay;
use App\Actions\Money\RecordMoneyEntry;
use App\Actions\Money\SaveMoneyAccount;
use App\Actions\Parts\AdjustStock;
use App\Actions\Parts\BuyParts;
use App\Actions\Parts\HoldCart;
use App\Actions\Parts\ReturnParts;
use App\Actions\Parts\ReturnToSupplier;
use App\Actions\Parts\SavePart;
use App\Actions\Parts\SellParts;
use App\Actions\Parts\WaivePartSale;
use App\Actions\People\SaveCustomer;
use App\Actions\People\SaveStaff;
use App\Actions\People\SaveSupplier;
use App\Actions\Settings\UpdateShopSettings;
use App\Actions\Suppliers\PaySupplier;
use App\Actions\Users\SaveUser;
use App\Enums\ListType;
use App\Enums\LoanEntryType;
use App\Enums\UserRole;
use App\Models\ChargeType;
use App\Models\CngUnit;
use App\Models\Contract;
use App\Models\Customer;
use App\Models\Expense;
use App\Models\ExpenseCategory;
use App\Models\JournalEntry;
use App\Models\Lending;
use App\Models\Loan;
use App\Models\LoanEntry;
use App\Models\MoneyAccount;
use App\Models\Operation;
use App\Models\Part;
use App\Models\PartSale;
use App\Models\Staff;
use App\Models\Supplier;
use App\Models\User;
use App\Support\Money;
use Carbon\Carbon;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Three months of made-up business, to try the app with. To stop it, comment out its line in DatabaseSeeder.
 *
 * Everything is saved through the same actions as the pages, so the stock, dues and books are right. It fills only a shop
 * without entries, because entries cannot be taken out of the books later, and never the live shop.
 */
class DemoDataSeeder extends Seeder
{
    /** The demo salesman logs in with these. */
    private const SALESMAN_PHONE = '01700000002';

    private const SALESMAN_PASSWORD = 'demo12345';

    private CarbonImmutable $today;

    private User $owner;

    private User $salesman;

    /** @var array<string, MoneyAccount> */
    private array $accounts = [];

    /** @var array<string, Part> */
    private array $parts = [];

    /** @var array<string, Customer> */
    private array $customers = [];

    /** @var array<string, Supplier> */
    private array $suppliers = [];

    /** @var array<string, Staff> */
    private array $staff = [];

    /** @var array<string, CngUnit> */
    private array $units = [];

    public function run(): void
    {
        $owner = User::query()->where('role', UserRole::SuperAdmin)->orderBy('id')->first();

        if (app()->isProduction() || $owner === null || JournalEntry::query()->exists()) {
            $this->command?->warn('No demo data added: it needs an owner and a shop without entries, and never goes into the live shop.');

            return;
        }

        $this->owner = $owner;
        $this->today = CarbonImmutable::today();
        $before = Auth::user();

        try {
            DB::transaction(function (): void {
                $this->on(90, $this->setUpShop(...));
                $this->on(89, $this->buyFirstStock(...));
                $this->tradeCng();
                $this->tradeMobil();
                $this->payCosts();
                $this->on(1, $this->closeDay(...));
                $this->on(0, $this->workToday(...));
            });
        } finally {
            $before === null ? Auth::logout() : Auth::setUser($before);
        }
    }

    /**
     * Do this as it was that many days ago.
     */
    private function on(int $daysAgo, Closure $work, ?User $user = null): mixed
    {
        Auth::setUser($user ?? $this->owner);
        $day = $this->today->subDays($daysAgo);

        return Carbon::withTestNow($daysAgo === 0 ? now() : $day->setTime(11, 0), $work);
    }

    private function setUpShop(): void
    {
        app(UpdateShopSettings::class)->handle(['sells_spare_parts' => true]);
        $this->salesman = app(SaveUser::class)->handle(['name' => 'Demo Salesman', 'phone' => self::SALESMAN_PHONE, 'role' => UserRole::Salesman->value, 'password' => self::SALESMAN_PASSWORD]);

        $this->accounts['cash'] = MoneyAccount::query()->orderBy('id')->firstOrFail();
        $this->accounts['bank'] = app(SaveMoneyAccount::class)->handle(['type' => 'bank', 'name' => 'BRAC Bank', 'bank_name' => 'BRAC Bank', 'branch' => 'Mirpur', 'account_number' => '1501000000001']);
        $this->accounts['bkash'] = app(SaveMoneyAccount::class)->handle(['type' => 'mobile', 'name' => 'bKash']);
        $this->money('owner_in', '3000000', 'bank', 'Owner capital');
        $this->money('owner_in', '300000', 'cash', 'Owner capital');

        foreach ([
            ['Karim Mia', '01811000001', 'Mirpur, Dhaka'], ['Rahim Uddin', '01811000002', 'Uttara, Dhaka'], ['Jamal Hossain', '01811000003', 'Savar, Dhaka'],
            ['Selim Reza', '01811000004', 'Tongi, Gazipur'], ['Abdul Mannan', '01811000005', 'Jatrabari, Dhaka'], ['Sumon Garage', '01811000006', 'Mohammadpur, Dhaka'],
        ] as $index => [$name, $phone, $address]) {
            $this->customers[$name] = app(SaveCustomer::class)->handle([
                'name' => $name, 'phone' => $phone, 'address' => $address, 'nid' => (string) (1990000001 + $index), 'guarantor_name' => 'Guarantor of '.$name, 'guarantor_phone' => '0191100000'.($index + 1),
            ]);
        }

        foreach (['Uttara Motors' => '01711000001', 'Dhaka Lubricants' => '01711000002', 'City Auto Parts' => '01711000003'] as $name => $phone) {
            $this->suppliers[$name] = app(SaveSupplier::class)->handle(['name' => $name, 'phone' => $phone, 'address' => 'Dhaka']);
        }

        foreach (['Rubel' => '01611000001', 'Shakil' => '01611000002'] as $name => $phone) {
            $this->staff[$name] = app(SaveStaff::class)->handle(['name' => $name, 'phone' => $phone]);
        }

        $this->addProducts();
    }

    private function addProducts(): void
    {
        $add = fn (ListType $list, array $data): string => (string) app(SaveListItem::class)->handle($list, $data)->id;
        $bottle = $add(ListType::Units, ['name' => 'Bottle']);
        $piece = $add(ListType::Units, ['name' => 'Piece']);
        $brands = $categories = [];

        foreach ([
            ['Shell Helix', 'Shell', 'Engine oil', '20W-50', '1 L', '650', 'D1001', 'mobil'], ['Shell Helix', 'Shell', 'Engine oil', '20W-50', '4 L', '2450', 'D1004', 'mobil'],
            ['Mobil Super', 'Mobil', 'Engine oil', '5W-30', '4 L', '3200', 'D1014', 'mobil'], ['Castrol Active', 'Castrol', 'Engine oil', '4T', '1 L', '720', 'D1021', 'mobil'],
            ['Gulf Gear', 'Gulf', 'Gear oil', 'EP 90', '1 L', '480', 'D2001', 'mobil'], ['Total Coolant', 'Total', 'Coolant', '', '1 L', '320', 'D3001', 'mobil'],
            ['Bosch Brake Oil', 'Bosch', 'Brake oil', 'DOT 4', '500 ml', '390', 'D4001', 'mobil'], ['Lithium Grease', 'Gulf', 'Grease', '', '500 g', '260', 'D5001', 'mobil'],
            ['Brake Shoe', 'Bosch', 'Brake parts', '', '', '450', 'D9001', 'spare'], ['Clutch Cable', 'Bajaj Parts', 'Cables', '', '', '280', 'D9002', 'spare'],
        ] as [$name, $brand, $category, $grade, $size, $price, $code, $kind]) {
            $brands[$brand] ??= $add(ListType::Brands, ['name' => $brand, 'used_for' => 'parts']);
            $categories[$category] ??= $add(ListType::PartCategories, ['name' => $category, 'kind' => $kind]);
            $this->parts[$code] = app(SavePart::class)->handle([
                'name' => $name, 'brand_id' => $brands[$brand], 'category_id' => $categories[$category], 'unit_id' => $kind === 'mobil' ? $bottle : $piece,
                'grade' => $grade, 'size' => $size, 'sale_price' => $price, 'min_stock' => '5', 'code' => $code,
            ]);
        }
    }

    private function buyFirstStock(): void
    {
        $this->buyParts('Dhaka Lubricants', ['D1001' => ['80', '40000'], 'D1004' => ['20', '40000'], 'D1014' => ['12', '32400'], 'D1021' => ['50', '28000'], 'D2001' => ['40', '14000'], 'D3001' => ['40', '8400'], 'D4001' => ['30', '8400'], 'D5001' => ['6', '1020']], '100000', 'bank', 'DL-1001', '1500');
        $this->buyParts('City Auto Parts', ['D9001' => ['20', '6000'], 'D9002' => ['25', '4500']], '10500', 'cash', 'CA-501');

        $brand = app(SaveListItem::class)->handle(ListType::Brands, ['name' => 'Bajaj', 'used_for' => 'cng']);
        $model = app(SaveListItem::class)->handle(ListType::CngModels, ['name' => 'RE 4S', 'parent_id' => $brand->id]);
        $color = app(SaveListItem::class)->handle(ListType::CngColors, ['name' => 'Green']);
        $row = fn (int $number): array => [
            'brand_id' => (string) $brand->id, 'model_id' => (string) $model->id, 'color_id' => (string) $color->id,
            'chassis_no' => 'DEMOCH'.$number, 'engine_no' => 'DEMOEN'.$number, 'price' => '420000', 'carrying' => '2000', 'decoration' => $number === 2 ? '5000' : '',
        ];

        foreach (['420000', '420000', '420000', '420000', '320000', ''] as $index => $paid) {
            $purchase = app(BuyCng::class)->handle($this->id(), [
                'date' => $this->date(), 'supplier_id' => (string) $this->suppliers['Uttara Motors']->id, 'invoice_no' => 'UM-2001', 'note' => '',
                'units' => [$row($index + 1)], 'extra_lines' => $this->lines('cash'), 'paid_now' => $paid, 'paid_lines' => $this->lines('bank'),
            ]);
            $unit = $purchase->units->sole();
            $this->units[$unit->chassis_no] = $unit;
        }
    }

    private function tradeCng(): void
    {
        $this->on(86, fn () => app(AddUnitCosts::class)->handle($this->id(), $this->units['DEMOCH1']->id, ['costs' => [['type' => 'other', 'name' => 'Registration papers', 'amount' => '8000']], 'date' => $this->date(), 'note' => '', 'lines' => $this->lines('cash')]));

        // On time, with the next instalment still to come.
        $onTime = $this->on(80, fn (): Contract => $this->sellCng('DEMOCH1', 'Karim Mia', '520000', '220000', 30));
        $this->on(50, fn () => $this->receiveInstalment($onTime, '27500', 'cash'));
        $this->on(20, fn () => $this->receiveInstalment($onTime, '27500', 'bkash'));

        // Behind, with a late fee.
        $late = $this->on(75, fn (): Contract => $this->sellCng('DEMOCH2', 'Rahim Uddin', '510000', '210000', 25));
        $this->on(48, fn () => $this->receiveInstalment($late, '27500', 'cash'));
        $this->on(10, fn () => $this->change(ChargeLateFee::class, $late, ['amount' => '1000', 'due_date' => $this->date(), 'reason' => 'Late instalment']));

        // Paid off early with some interest forgiven.
        $settled = $this->on(70, fn (): Contract => $this->sellCng('DEMOCH3', 'Jamal Hossain', '515000', '415000', 30));
        $this->on(30, fn () => $this->change(SettleContract::class, $settled, ['received' => '105000', 'reason' => 'Paid early']));

        // New dates agreed.
        $moved = $this->on(60, fn (): Contract => $this->sellCng('DEMOCH4', 'Selim Reza', '505000', '305000', 30));
        $this->on(28, fn () => $this->change(RescheduleContract::class, $moved, ['months' => '10', 'first_due_date' => $this->today->addDays(5)->toDateString(), 'reason' => 'Asked for more time']));

        // Brought back.
        $returned = $this->on(55, fn (): Contract => $this->sellCng('DEMOCH5', 'Abdul Mannan', '500000', '200000', 30));
        $this->on(15, fn () => $this->change(ReturnCng::class, $returned, ['agreed_value' => '400000', 'refund' => '50000', 'reason' => 'Could not pay on']));

        $this->on(40, fn () => $this->paySupplier('Uttara Motors', '300000', 'bank'));
    }

    private function tradeMobil(): void
    {
        $regular = ['D1001', 'D1021', 'D2001', 'D3001', 'D4001', 'D1004', 'D9001', 'D9002'];

        foreach (range(84, 2, -4) as $index => $daysAgo) {
            $first = $regular[$index % count($regular)];
            $second = $regular[($index + 3) % count($regular)];
            $this->on($daysAgo, fn () => $this->sell([[$first, (string) (1 + $index % 2)], [$second, '1']], null, null, $index % 3 === 0 ? 'bkash' : 'cash'), $index % 2 === 0 ? $this->salesman : null);
        }

        // Partly paid, then some received and a little waived.
        $sale = $this->on(35, fn (): PartSale => $this->sell([['D1004', '2'], ['D2001', '4']], 'Sumon Garage', '3000', 'cash', ['discount_type' => 'flat', 'discount_value' => '120']));
        $this->on(21, fn () => $this->receiveDue($sale, '2500', 'bkash'));
        $this->on(14, fn () => app(WaivePartSale::class)->handle($this->id(), $sale->id, ['date' => $this->date(), 'amount' => '100', 'reason' => 'Regular customer']));

        // Not paid at all yet.
        $this->on(9, fn () => $this->sell([['D1021', '3'], ['D4001', '2']], 'Selim Reza', '0', data: ['charges' => [['charge_type_id' => (string) ChargeType::query()->orderBy('id')->value('id'), 'amount' => '150']]]));

        $returned = $this->on(8, fn (): PartSale => $this->sell([['D1001', '3']], 'Karim Mia', null));
        $this->on(6, fn () => app(ReturnParts::class)->handle($this->id(), [
            'date' => $this->date(), 'part_sale_id' => (string) $returned->id, 'lines' => $this->lines('cash'), 'note' => 'Wrong grade',
            'items' => [['part_id' => (string) $this->parts['D1001']->id, 'qty' => '1', 'value' => '650', 'back_to_stock' => '1']],
        ]));

        $this->on(25, fn () => $this->buyParts('Dhaka Lubricants', ['D1001' => ['30', '15300'], 'D1021' => ['20', '11400']], '10000', 'bank', 'DL-1048'));
        $this->on(12, fn () => $this->paySupplier('Dhaka Lubricants', '40000', 'bank'));
        $this->on(17, fn () => app(ReturnToSupplier::class)->handle($this->id(), [
            'date' => $this->date(), 'supplier_id' => (string) $this->suppliers['Dhaka Lubricants']->id, 'refund' => '', 'lines' => $this->lines('cash'), 'note' => 'Old stock',
            'items' => [['part_id' => (string) $this->parts['D2001']->id, 'qty' => '5', 'value' => '1750']],
        ]));
        $this->on(18, fn () => $this->adjust('D3001', 'damage', '2', 'Leaking bottles'));

        // Everything sold, so the page shows a product that is out of stock and one that is low.
        $this->on(7, fn () => $this->sell([['D5001', '6']], null, null));
        $this->on(5, fn () => $this->sell([['D1014', '9']], 'Sumon Garage', null, 'bank'));
    }

    private function payCosts(): void
    {
        $names = ExpenseCategory::query()->where('is_system', false)->where('is_active', true)->orderBy('id')->pluck('id')->all();
        $expense = fn (string $amount, int $category, array $data = []): Expense => app(RecordExpense::class)->handle($this->id(), [
            'expense_category_id' => (string) $names[$category], 'division' => 'common', 'period' => now()->format('Y-m'), 'amount' => $amount, 'date' => $this->date(),
            'staff_id' => '', 'advance_used' => '', 'pay' => 'all', 'paid_now' => '', 'lines' => $this->lines('cash'), 'note' => '', ...$data,
        ]);

        $recurring = $this->on(85, fn () => app(SaveRecurringExpense::class)->handle([
            'name' => 'Shop rent', 'expense_category_id' => (string) $names[0], 'division' => 'common', 'amount' => '15000', 'staff_id' => '',
            'day_of_month' => '5', 'starts_on' => now()->format('Y-m'), 'ends_on' => '',
        ]));

        foreach ([84, 54] as $daysAgo) {
            $this->on($daysAgo, fn () => app(PayRecurringExpense::class)->handle($this->id(), $recurring->id, now()->format('Y-m'), [
                'amount' => '15000', 'date' => $this->date(), 'advance_used' => '', 'pay' => 'all', 'paid_now' => '', 'lines' => $this->lines('bank'), 'note' => '',
            ]));
        }

        $this->on(45, fn () => app(GiveAdvance::class)->handle($this->id(), ['staff_id' => (string) $this->staff['Rubel']->id, 'amount' => '5000', 'date' => $this->date(), 'lines' => $this->lines('cash'), 'note' => 'Family need']));
        $this->on(40, fn () => $expense('12000', 2, ['staff_id' => (string) $this->staff['Rubel']->id, 'advance_used' => '2000']));
        $this->on(38, fn () => $expense('10000', 2, ['staff_id' => (string) $this->staff['Shakil']->id]));
        $this->on(29, fn () => $expense('850', 3));
        $this->on(16, fn () => $expense('1200', 5, ['division' => 'parts']));

        $bill = $this->on(22, fn (): Expense => $expense('3800', 1, ['pay' => 'none', 'lines' => []]));
        $this->on(11, fn () => app(PayExpense::class)->handle($this->id(), $bill->id, ['amount' => '2000', 'date' => $this->date(), 'note' => '', 'lines' => $this->lines('cash')]));

        $this->on(65, fn () => $this->money('deposit_paid', '20000', 'bank', 'Shop deposit'));
        $this->on(33, fn () => $this->money('transfer', '100000', 'cash', 'To the bank', 'bank'));
        $this->on(19, fn () => $this->money('owner_out', '15000', 'cash', 'Owner took'));
        $this->lendMoney();
        $this->takeLoans();
        $this->on(13, fn () => $this->money('other_income', '1500', 'cash', 'Old drums sold'));
    }

    /**
     * One borrower who is paying back with interest, and one who should have paid by now.
     */
    private function lendMoney(): void
    {
        $lend = fn (string $name, string $phone, string $amount, array $data): Lending => app(LendMoney::class)->handle($this->id(), [
            'borrower_id' => '', 'new_borrower' => ['name' => $name, 'phone' => $phone, 'note' => ''], 'description' => '', 'amount' => $amount, 'already_running' => false, 'date' => $this->date(),
            'return_date' => '', 'interest_type' => 'none', 'interest_value' => '', 'note' => '', 'lines' => $this->lines('cash'), ...$data,
        ]);

        $lending = $this->on(48, fn (): Lending => $lend('Habib Khan', '01711000071', '20000', ['description' => 'Shop stock', 'interest_type' => 'fixed', 'interest_value' => '2000', 'return_date' => today()->addDays(90)->toDateString()]));
        $this->on(37, fn (): Lending => $lend('Monir Hossain', '01711000072', '5000', ['return_date' => today()->addDays(20)->toDateString()]));
        $this->on(15, fn () => app(ReceiveLending::class)->handle($this->id(), ['lending_id' => (string) $lending->id, 'amount' => '8800', 'principal' => '8000', 'interest' => '800', 'date' => $this->date(), 'note' => '', 'lines' => $this->lines('cash')]));
    }

    /**
     * A bank loan with monthly installments, and a CC the bank adds interest to.
     */
    private function takeLoans(): void
    {
        $add = fn (array $data): Loan => app(AddLoan::class)->handle($this->id(), [
            'already_running' => '0', 'date' => $this->date(), 'owed_on' => $this->date(), 'reference' => '', 'end_date' => '', 'note' => '',
            'installments' => '', 'installment_amount' => '', 'every_months' => '1', 'first_due_date' => '', 'lines' => $this->lines('bank'), ...$data,
        ]);
        $enter = fn (LoanEntryType $type, Loan $loan, string $amount, string $interest = '0'): LoanEntry => app(SaveLoanEntry::class)->handle($this->id(), $type, $loan->id, [
            'amount' => $amount, 'principal' => Money::sub($amount, $interest), 'interest' => $interest, 'date' => $this->date(), 'note' => '', 'lines' => $this->lines('bank'),
        ]);

        $term = $this->on(50, fn (): Loan => $add([
            'name' => 'BRAC term loan', 'lender' => 'BRAC Bank', 'kind' => 'term', 'amount' => '500000', 'approved_amount' => '500000', 'interest_rate' => '12',
            'installments' => '24', 'installment_amount' => '23537', 'first_due_date' => today()->addMonthNoOverflow()->toDateString(),
        ]));
        $this->on(19, fn (): LoanEntry => $enter(LoanEntryType::Repaid, $term, '23537', '5000'));

        $cc = $this->on(45, fn (): Loan => $add(['name' => 'City CC', 'lender' => 'City Bank', 'kind' => 'cc', 'amount' => '200000', 'approved_amount' => '500000', 'interest_rate' => '']));
        $this->on(16, fn (): LoanEntry => $enter(LoanEntryType::Interest, $cc, '2100'));
        $this->on(12, fn (): LoanEntry => $enter(LoanEntryType::Repaid, $cc, '50000'));
    }

    private function closeDay(): void
    {
        $counts = MoneyAccount::query()->with('account')->orderBy('id')->get()->mapWithKeys(fn (MoneyAccount $account): array => [$account->id => $account->balance()])->all();
        app(CloseDay::class)->handle($this->id(), (int) Operation::query()->max('id'), $this->date(), $counts);
    }

    private function workToday(): void
    {
        $this->sell([['D1001', '2'], ['D3001', '1']], null, null);
        $this->sell([['D1021', '1'], ['D2001', '1']], 'Rahim Uddin', '700', 'bkash');
        app(HoldCart::class)->handle($this->saleForm([['D4001', '1'], ['D1004', '1']], 'Jamal Hossain', '', 'cash'), 'Blue CNG');
    }

    private function sellCng(string $chassis, string $customer, string $price, string $down, int $firstDueIn): Contract
    {
        return app(SellCng::class)->handle($this->id(), [
            'date' => $this->date(), 'cng_unit_id' => (string) $this->units[$chassis]->id, 'customer_id' => (string) $this->customers[$customer]->id, 'new_customer' => null,
            'sale_price' => $price, 'discount_type' => '', 'discount_value' => '', 'down_payment' => $down, 'lines' => $this->lines('cash'), 'months' => '12', 'interest_rate' => '10',
            'interest_total' => bcdiv(bcsub($price, $down), '10'), 'first_due_date' => today()->addDays($firstDueIn)->toDateString(), 'note' => '',
        ]);
    }

    /**
     * @param  class-string  $change
     * @param  array<string, mixed>  $data
     */
    private function change(string $change, Contract $contract, array $data): void
    {
        app($change)->handle($this->id(), $contract->id, ['date' => $this->date(), 'lines' => $this->lines('cash'), ...$data]);
    }

    private function receiveInstalment(Contract $contract, string $amount, string $account): void
    {
        app(ReceivePayment::class)->handle($this->id(), $contract->customer_id, $this->date(), [$contract->id => $amount], $this->lines($account));
    }

    private function receiveDue(PartSale $sale, string $amount, string $account): void
    {
        app(ReceivePayment::class)->handle($this->id(), $sale->customer_id, $this->date(), [], $this->lines($account), null, [$sale->id => $amount]);
    }

    /**
     * @param  list<array{string, string}>  $items  product code and quantity
     * @param  string|null  $paid  null when all of it was paid
     * @param  array<string, string>  $data
     */
    private function sell(array $items, ?string $customer, ?string $paid, string $account = 'cash', array $data = []): PartSale
    {
        $form = [...$this->saleForm($items, $customer, $paid ?? '', $account), ...$data];

        if ($paid === null) {
            $form['paid_now'] = app(SellParts::class)->read($form)[0]['total'];
        }

        return app(SellParts::class)->handle($this->id(), $form);
    }

    /**
     * @param  list<array{string, string}>  $items
     * @return array<string, mixed>
     */
    private function saleForm(array $items, ?string $customer, string $paid, string $account): array
    {
        return [
            'date' => $this->date(), 'customer_id' => $customer === null ? '' : (string) $this->customers[$customer]->id, 'new_customer' => null,
            'items' => array_map(fn (array $item): array => ['part_id' => (string) $this->parts[$item[0]]->id, 'qty' => $item[1], 'unit_price' => $this->parts[$item[0]]->sale_price, 'discount_type' => '', 'discount_value' => ''], $items),
            'discount_type' => '', 'discount_value' => '', 'paid_now' => $paid, 'lines' => $this->lines($account), 'note' => '',
        ];
    }

    /**
     * @param  array<string, array{string, string}>  $items  quantity and price of all of it, by product code
     */
    private function buyParts(string $supplier, array $items, string $paid, string $account, string $invoice, string $extra = ''): void
    {
        app(BuyParts::class)->handle($this->id(), [
            'date' => $this->date(), 'supplier_id' => (string) $this->suppliers[$supplier]->id, 'invoice_no' => $invoice, 'note' => '', 'extra_cost' => $extra, 'extra_lines' => $this->lines('cash'),
            'paid_now' => $paid, 'paid_lines' => $this->lines($account),
            'items' => array_map(fn (string $code): array => ['part_id' => (string) $this->parts[$code]->id, 'qty' => $items[$code][0], 'total' => $items[$code][1]], array_keys($items)),
        ]);
    }

    private function paySupplier(string $supplier, string $amount, string $account): void
    {
        app(PaySupplier::class)->handle($this->id(), ['type' => 'paid', 'supplier_id' => (string) $this->suppliers[$supplier]->id, 'amount' => $amount, 'date' => $this->date(), 'note' => '', 'lines' => $this->lines($account)]);
    }

    private function adjust(string $code, string $kind, string $qty, string $note): void
    {
        app(AdjustStock::class)->handle($this->id(), ['date' => $this->date(), 'part_id' => (string) $this->parts[$code]->id, 'kind' => $kind, 'qty' => $qty, 'note' => $note]);
    }

    private function money(string $type, string $amount, string $account, string $note, ?string $to = null): void
    {
        app(RecordMoneyEntry::class)->handle($this->id(), [
            'type' => $type, 'date' => $this->date(), 'money_account_id' => (string) $this->accounts[$account]->id,
            'to_money_account_id' => $to === null ? '' : (string) $this->accounts[$to]->id, 'amount' => $amount, 'fee' => '', 'note' => $note,
        ]);
    }

    /**
     * @return list<array{money_account_id: string, amount: string}>
     */
    private function lines(string $account): array
    {
        return [['money_account_id' => (string) $this->accounts[$account]->id, 'amount' => '']];
    }

    private function date(): string
    {
        return today()->toDateString();
    }

    private function id(): string
    {
        return (string) Str::uuid();
    }
}
