<?php

use App\Actions\Cng\SettleContract;
use App\Enums\AccountCode;
use App\Enums\Division;
use App\Models\Customer;
use App\Models\MoneyAccount;
use App\Models\Part;
use App\Models\Staff;
use App\Models\User;
use App\Services\AccountsChecker;
use App\Support\Money;
use Illuminate\Support\Facades\DB;

/**
 * The example in documents/04-accounting.md.
 */
it('ends the golden scenario with the right cash and profit', function () {
    $this->travelTo('2026-12-20 11:00:00');
    $this->actingAs(User::factory()->owner()->create());
    $cash = MoneyAccount::sole();

    recordMoney('owner_in', '1000000', ['date' => '2026-12-20']);
    expect($cash->balance())->toBe('1000000.00');
    $unit = buyCng([cngRow(['price' => '440000'])], ['paid_now' => '300000', 'extra_cost' => '10000'])->units->sole();
    expect($cash->balance())->toBe('690000.00')->and($unit->total_cost)->toBe('450000.00');
    $contract = sellCng($unit);
    expect($cash->balance())->toBe('890000.00')->and($contract->installments->first()->amount)->toBe('27500.00');
    receiveKisti($contract, '27500');
    expect($cash->balance())->toBe('917500.00');
    changeContract(SettleContract::class, $contract, ['received' => '282500']);

    expect($cash->balance())->toBe('1200000.00')->and(balanceOf(AccountCode::SettlementLoss))->toBe('0.00');

    $mobil = Part::factory()->create();
    buyParts([partRow($mobil, '100', '50000')], ['paid_now' => '50000']);
    expect($cash->balance())->toBe('1150000.00');
    sellParts([saleRow($mobil, '40', '650')], ['customer_id' => (string) Customer::factory()->create()->id, 'paid_now' => '20000']);
    expect($cash->balance())->toBe('1170000.00');
    recordExpense('15000');
    expect($cash->balance())->toBe('1155000.00');
    $staff = Staff::factory()->create();
    giveAdvance($staff, '3000');
    expect($cash->balance())->toBe('1152000.00');
    recordExpense('12000', ['staff_id' => (string) $staff->id, 'advance_used' => '3000']);
    expect($cash->balance())->toBe('1143000.00');
    recordExpense('4000', ['pay' => 'none']);
    expect($cash->balance())->toBe('1143000.00');
    recordMoney('owner_out', '10000', ['date' => '2026-12-20']);
    expect($cash->balance())->toBe('1133000.00');

    $profits = DB::table('journal_lines')->join('accounts', 'accounts.id', '=', 'account_id')->whereIn('type', ['income', 'expense'])
        ->groupBy('division')->selectRaw('division, sum(credit - debit)::text as profit')->pluck('profit', 'division');
    expect($profits->get(Division::Cng->value))->toBe('60000.00')->and($profits->get(Division::Parts->value))->toBe('6000.00')->and($profits->get(Division::Common->value))->toBe('-31000.00')
        ->and(Money::sum($profits))->toBe('35000.00')
        ->and(balanceOf(AccountCode::CustomerBaki))->toBe('6000.00')->and(balanceOf(AccountCode::PartsStock))->toBe('30000.00')
        ->and(balanceOf(AccountCode::SupplierDena))->toBe('140000.00')->and(balanceOf(AccountCode::UnpaidBills))->toBe('4000.00')
        ->and(balanceOf(AccountCode::UnearnedInterest))->toBe('0.00')->and(balanceOf(AccountCode::StaffAdvance))->toBe('0.00')
        ->and(app(AccountsChecker::class)->run())->toBe([]);
});
