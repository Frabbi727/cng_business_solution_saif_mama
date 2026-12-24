<?php

use App\Actions\Cng\SettleContract;
use App\Enums\AccountCode;
use App\Enums\Division;
use App\Models\MoneyAccount;
use App\Models\User;
use App\Services\AccountsChecker;
use App\Support\Money;
use Illuminate\Support\Facades\DB;

/**
 * The example in documents/04-accounting.md. Steps 6 to 12 come with parts, expenses and staff.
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

    $profit = DB::table('journal_lines')->join('accounts', 'accounts.id', '=', 'account_id')->whereIn('type', ['income', 'expense'])
        ->where('division', Division::Cng)->selectRaw('sum(credit - debit)::text as profit')->value('profit');
    expect($cash->balance())->toBe('1200000.00')->and($profit)->toBe('60000.00')->and(balanceOf(AccountCode::SettlementLoss))->toBe('0.00')
        ->and(Money::negate(balanceOf(AccountCode::SupplierDena)))->toBe('-140000.00')->and(app(AccountsChecker::class)->run())->toBe([]);
});
