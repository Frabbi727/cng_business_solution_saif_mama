<?php

use App\Actions\Cng\ChargeLateFee;
use App\Actions\Cng\CorrectContract;
use App\Actions\Cng\CorrectContractAdjustment;
use App\Actions\Cng\CorrectContractReschedule;
use App\Actions\Cng\CorrectContractReturn;
use App\Actions\Cng\RescheduleContract;
use App\Actions\Cng\ReturnCng;
use App\Actions\Cng\SettleContract;
use App\Actions\Cng\WaiveAmount;
use App\Actions\Customers\CorrectCustomerPayment;
use App\Actions\DocumentCorrection;
use App\Models\CngUnit;
use App\Models\Contract;
use App\Models\Customer;
use App\Models\MoneyAccount;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Two CNGs, two customers and the steps of a full contract, on a test case.
 */
function prepareContractSteps(TestCase $test): void
{
    $test->travelTo(CarbonImmutable::parse('2026-12-20 11:00', 'Asia/Dhaka'));
    $test->actingAs(User::factory()->owner()->create());
    $test->bank = addMoneyAccount('City Bank', 'bank');
    $test->customers = [Customer::factory()->create(['name' => 'Karim']), Customer::factory()->create(['name' => 'Rahim'])];
    recordMoney('owner_in', '2000000', ['date' => '2026-12-01']);
    $test->units = [];

    foreach (['450000', '400000'] as $price) {
        $test->units[] = buyCng([cngRow(['price' => $price])], ['date' => '2026-12-05'])->units->sole();
    }

    $test->steps = [
        'sale' => [...saleForm($test->units[0], ['customer_id' => (string) $test->customers[0]->id]), 'date' => '2026-12-10', 'first_due_date' => '2027-01-10'],
        'payment' => ['date' => '2026-12-12', 'amount' => '27500', 'lines' => cashLine()],
        'waiver' => ['date' => '2026-12-13', 'amount' => '5000', 'note' => 'k'],
        'fee' => ['date' => '2026-12-14', 'amount' => '500', 'due_date' => '2027-01-25', 'note' => 'k'],
        'dates' => ['date' => '2026-12-15', 'months' => '7', 'first_due_date' => '2027-02-28', 'note' => 'k'],
        'second' => ['date' => '2026-12-16', 'amount' => '20000', 'lines' => cashLine()],
        'settle' => ['date' => '2026-12-18', 'received' => '200000', 'lines' => cashLine(), 'note' => 'k'],
        'return' => ['date' => '2026-12-18', 'agreed_value' => '300000', 'refund' => '1000', 'lines' => cashLine(), 'note' => 'k'],
    ];
}

/**
 * @return list<array{money_account_id: int, amount: string}>
 */
function cashLine(): array
{
    return [['money_account_id' => MoneyAccount::query()->orderBy('id')->value('id'), 'amount' => '']];
}

/**
 * Enter the steps one after another. A step that is null does not happen.
 *
 * @param  array<string, array<string, mixed>|null>  $steps
 * @return array<string, Model> what was saved, by step
 */
function enterSteps(array $steps): array
{
    $steps = array_filter($steps);
    $saved = ['sale' => $contract = sellCng(CngUnit::findOrFail($steps['sale']['cng_unit_id']), $steps['sale'])];
    $changes = ['waiver' => WaiveAmount::class, 'fee' => ChargeLateFee::class, 'dates' => RescheduleContract::class, 'settle' => SettleContract::class, 'return' => ReturnCng::class];

    foreach (array_diff_key($steps, ['sale' => 1]) as $step => $data) {
        $saved[$step] = isset($changes[$step]) ? changeContract($changes[$step], $contract, ['reason' => 'k', ...$data]) : receiveKisti($contract, $data['amount'], $data);
    }

    return $saved;
}

/**
 * Everything the owner can see or that the books hold, without ids and numbers.
 *
 * @return array<string, mixed>
 */
function wholePicture(): array
{
    $rows = fn (string $table, string $columns) => DB::table($table)->whereNull('cancelled_at')->orderBy('sequence')->selectRaw($columns)->get()->map(fn (object $row): array => (array) $row)->all();

    return [
        'books' => DB::table('journal_lines')->join('journal_entries', 'journal_entries.id', '=', 'journal_entry_id')->join('accounts', 'accounts.id', '=', 'account_id')
            ->leftJoin('customers', 'customers.id', '=', 'customer_id')->groupByRaw('1')->havingRaw('sum(debit - credit) <> 0')->orderByRaw('1')
            ->selectRaw("concat_ws('/', journal_entries.date, code, customers.name) as place, sum(debit - credit)::text as balance")->pluck('balance', 'place')->all(),
        'contracts' => $rows('contracts', 'customer_id, cng_unit_id, date, sale_price, discount_amount, unit_cost, down_payment, principal, interest_total, tenure_months, first_due_date, schedule_base, status, closed_at'),
        'payments' => $rows('customer_payments', 'date, amount, interest_part'),
        'adjustments' => $rows('contract_adjustments', 'type, date, amount, interest_part, loss_part, due_date'),
        'returns' => $rows('contract_returns', 'date, agreed_value, refund, due_before, interest_before'),
        'kisti' => DB::table('contract_installments')->join('contracts', 'contracts.id', '=', 'contract_id')->whereNull('cancelled_at')->orderBy('number')->get(['number', 'due_date', 'amount'])->map(fn (object $row): array => (array) $row)->all(),
        'units' => DB::table('cng_units')->orderBy('id')->get(['id', 'status', 'total_cost'])->map(fn (object $row): array => (array) $row)->all(),
    ];
}

/**
 * What the shop would look like if everything had been entered right the first time.
 *
 * @param  array<string, array<string, mixed>|null>  $steps
 * @return array<string, mixed>
 */
function pictureOf(array $steps): array
{
    DB::beginTransaction();
    enterSteps($steps);
    $picture = wholePicture();
    DB::rollBack();

    return $picture;
}

/**
 * The correction of each step.
 *
 * @return class-string<DocumentCorrection>
 */
function correctionOf(string $step): string
{
    return [
        'sale' => CorrectContract::class, 'payment' => CorrectCustomerPayment::class, 'second' => CorrectCustomerPayment::class, 'waiver' => CorrectContractAdjustment::class,
        'fee' => CorrectContractAdjustment::class, 'settle' => CorrectContractAdjustment::class, 'dates' => CorrectContractReschedule::class, 'return' => CorrectContractReturn::class,
    ][$step];
}

/**
 * Enter one step wrong, correct it, and expect everything to be as if it had been entered right.
 *
 * @param  array<string, mixed>  $wrong
 * @param  string  $end  settle or return
 */
function expectCorrectedLikeRight(TestCase $test, string $step, array $wrong, string $end): void
{
    $right = [...$test->steps, $end === 'settle' ? 'return' : 'settle' => null];
    $clean = pictureOf($right);
    $lines = fn (array $data): array => array_map(fn (mixed $value): mixed => $value === 'bank' ? [['money_account_id' => $test->bank->id, 'amount' => '']] : $value, $data);
    $wrong = match (true) {
        isset($wrong['customer_id']) => ['customer_id' => (string) $test->customers[1]->id],
        isset($wrong['cng_unit_id']) => ['cng_unit_id' => (string) $test->units[1]->id],
        default => $lines($wrong),
    };
    $saved = enterSteps([...$right, $step => [...$right[$step], ...$wrong]]);
    expect(wholePicture())->not->toBe($clean);

    correctDocument(correctionOf($step), $saved[$step], $right[$step]);
    expect(wholePicture())->toBe($clean);
}
