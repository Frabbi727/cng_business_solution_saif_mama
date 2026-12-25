<?php

use App\Actions\Cng\AddUnitCost;
use App\Actions\Cng\ChargeLateFee;
use App\Actions\Cng\CorrectContract;
use App\Actions\Cng\CorrectContractAdjustment;
use App\Actions\Cng\CorrectContractReschedule;
use App\Actions\Cng\CorrectContractReturn;
use App\Actions\Cng\CorrectUnitCost;
use App\Actions\Cng\RescheduleContract;
use App\Actions\Cng\ReturnCng;
use App\Actions\Cng\SettleContract;
use App\Actions\Cng\WaiveAmount;
use App\Actions\Customers\CorrectCustomerPayment;
use App\Enums\AccountCode;
use App\Models\Customer;
use App\Models\MoneyAccount;
use App\Models\User;
use App\Services\AccountsChecker;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * The accounts worked out from what was typed, in whole paisa and with nothing from the app.
 *
 * @param  list<array<string, mixed>>  $units  each with its price and an ordered list of costs and sales
 * @return array<string, int>
 */
function plainCngAccounts(array $units): array
{
    $sum = array_fill_keys(['cash', 'baki', 'unearned', 'stock', 'sales', 'cost', 'interest', 'loss', 'other'], 0);

    foreach ($units as $unit) {
        $sum['cash'] -= $unit['price'];
        [$cost, $isSold] = [$unit['price'], false];

        foreach ($unit['events'] as $event) {
            if ($event['deleted']) {
                continue;
            }
            if ($event['kind'] === 'cost') {
                $sum['cash'] -= $event['amount'];
                $cost += $event['amount'];

                continue;
            }

            [$due, $left, $isSold] = [$event['price'] - $event['down'] + $event['interest'], $event['interest'], true];
            $sum['cash'] += $event['down'];
            $sum['sales'] += $event['price'];
            $sum['cost'] += $cost;

            foreach ($event['steps'] as $step) {
                if ($step['deleted']) {
                    continue;
                }
                if (in_array($step['kind'], ['payment', 'settle'], true) && $step['amount'] > 0) {
                    $part = $step['amount'] === $due ? $left : intdiv(2 * $step['amount'] * $left + $due, 2 * $due);
                    $sum['cash'] += $step['amount'];
                    $sum['interest'] += $part;
                    // In a settlement the maf is taken before the payment, so the payment takes what is left.
                    if ($step['kind'] === 'settle') {
                        $sum['interest'] -= $part;
                    } else {
                        [$due, $left] = [$due - $step['amount'], $left - $part];
                    }
                }
                if ($step['kind'] === 'settle') {
                    $maf = $due - $step['amount'];
                    $sum['loss'] += max(0, $maf - $left);
                    $sum['interest'] += max(0, $left - $maf);
                    [$due, $left] = [0, 0];
                } elseif ($step['kind'] === 'waiver') {
                    $sum['loss'] += max(0, $step['amount'] - $left);
                    [$due, $left] = [$due - $step['amount'], max(0, $left - $step['amount'])];
                } elseif ($step['kind'] === 'fee') {
                    $sum['other'] += $step['amount'];
                    $due += $step['amount'];
                } elseif ($step['kind'] === 'return') {
                    $sum['cash'] -= $step['refund'];
                    $lost = $due + $step['refund'] - $left - $step['amount'];
                    $sum[$lost > 0 ? 'loss' : 'other'] += abs($lost);
                    [$cost, $due, $left, $isSold] = [$step['amount'], 0, 0, false];
                }
            }
            $sum['baki'] += $due;
            $sum['unearned'] += $left;
        }
        $sum['stock'] += $isSold ? 0 : $cost;
    }

    return $sum;
}

it('matches a plain calculation through 150 mixed steps', function (int $seed) {
    $this->travelTo('2026-12-01 11:00:00');
    $this->actingAs(User::factory()->owner()->create());
    $random = randomizer($seed);
    $line = [['money_account_id' => MoneyAccount::sole()->id, 'amount' => '']];
    $customers = Customer::factory()->count(3)->create();
    $taka = fn (int $paisa): string => intdiv($paisa, 100).'.'.str_pad((string) ($paisa % 100), 2, '0', STR_PAD_LEFT);
    $between = fn (int $from, int $to): int => $random->getInt($from, max($from, $to));
    $changes = ['waiver' => WaiveAmount::class, 'fee' => ChargeLateFee::class, 'dates' => RescheduleContract::class, 'settle' => SettleContract::class, 'return' => ReturnCng::class];
    $fixes = ['payment' => CorrectCustomerPayment::class, 'waiver' => CorrectContractAdjustment::class, 'fee' => CorrectContractAdjustment::class, 'settle' => CorrectContractAdjustment::class, 'dates' => CorrectContractReschedule::class, 'return' => CorrectContractReturn::class];
    $units = [];
    $done = [];

    $form = fn (string $kind, array $step, string $date): array => ['date' => $date, 'reason' => 'k', 'note' => 'k', 'lines' => $line, ...match ($kind) {
        'settle' => ['received' => $taka($step['amount'])],
        'return' => ['agreed_value' => $taka($step['amount']), 'refund' => $taka($step['refund'])],
        'dates' => ['months' => (string) $step['months'], 'first_due_date' => '2027-01-31'],
        'fee' => ['amount' => $taka($step['amount']), 'due_date' => '2027-02-15'],
        default => ['amount' => $taka($step['amount'])],
    }];
    $saleTerms = function () use ($between, $random): array {
        $price = $between(100000, 900000);

        return ['price' => $price, 'down' => $random->getInt(1, 6) === 1 ? $price : $between(0, intdiv($price, 2)), 'interest' => $between(0, 90000)];
    };
    $saleData = fn (array $sale): array => ['sale_price' => $taka($sale['price']), 'down_payment' => $taka($sale['down']), 'interest_total' => $taka($sale['interest'])];
    $free = fn (array $sale): array => $sale['price'] === $sale['down'] ? [...$sale, 'interest' => 0] : $sale;

    for ($turn = 0; $turn < 150; $turn++) {
        $this->travelTo(now()->addHours(4));
        $today = today()->toDateString();
        $chance = $random->getInt(1, 100);
        $before = $units;
        $kind = 'none';

        try {
            if ($chance <= 12 || $units === []) {
                $kind = 'buy';
                $price = $between(100000, 500000);
                $unit = buyCng([cngRow(['price' => $taka($price)])], ['paid_now' => $taka($price)])->units->sole();
                $units[] = ['model' => $unit, 'price' => $price, 'events' => []];
            } else {
                $u = $random->getInt(0, count($units) - 1);
                $sales = array_keys(array_filter($units[$u]['events'], fn (array $event): bool => $event['kind'] === 'sale' && ! $event['deleted']));
                $s = $sales === [] ? null : $sales[$random->getInt(0, count($sales) - 1)];
                $steps = $s === null ? [] : array_keys(array_filter($units[$u]['events'][$s]['steps'], fn (array $step): bool => ! $step['deleted']));

                if ($chance <= 20) {
                    $kind = 'cost';
                    $amount = $between(100, 30000);
                    $model = app(AddUnitCost::class)->handle((string) Str::uuid(), $units[$u]['model']->id, ['type' => 'other', 'name' => 'x', 'amount' => $taka($amount), 'date' => $today, 'lines' => $line], true);
                    $units[$u]['events'][] = ['kind' => 'cost', 'amount' => $amount, 'deleted' => false, 'model' => $model];
                } elseif ($chance <= 40 || $s === null) {
                    $kind = 'sale';
                    $sale = $saleTerms();
                    $customer = $customers[$random->getInt(0, 2)];
                    $model = sellCng($units[$u]['model']->fresh(), ['customer_id' => (string) $customer->id, ...$saleData($sale)]);
                    $units[$u]['events'][] = ['kind' => 'sale', ...$free($sale), 'steps' => [], 'deleted' => false, 'model' => $model, 'customer' => $customer, 'date' => $today];
                } elseif ($chance <= 78) {
                    $kind = ['payment', 'payment', 'payment', 'waiver', 'fee', 'dates', 'settle', 'return'][$random->getInt(0, 7)];
                    $step = ['kind' => $kind, 'amount' => $between(100, $kind === 'fee' ? 5000 : 150000), 'refund' => $between(0, 20000), 'months' => $between(1, 9), 'deleted' => false, 'date' => $today];
                    $contract = $units[$u]['events'][$s]['model'];
                    $step['model'] = $kind === 'payment' ? receiveKisti($contract, $taka($step['amount'])) : changeContract($changes[$kind], $contract, $form($kind, $step, $today));
                    $units[$u]['events'][$s]['steps'][] = $step;
                } elseif ($chance <= 84) {
                    $kind = 'sale changed';
                    $event = &$units[$u]['events'][$s];
                    $sale = $saleTerms();
                    $isDeleted = $random->getInt(1, 3) === 1;
                    correctDocument(CorrectContract::class, $event['model'], $isDeleted ? null : [...saleForm($units[$u]['model'], ['customer_id' => (string) $event['customer']->id]), ...$saleData($sale), 'date' => $event['date'], 'first_due_date' => '2027-01-31']);
                    $event = $isDeleted ? [...$event, 'deleted' => true] : [...$event, ...$free($sale)];
                    unset($event);
                } elseif ($steps !== []) {
                    $event = &$units[$u]['events'][$s]['steps'][$steps[$random->getInt(0, count($steps) - 1)]];
                    $kind = $event['kind'].' changed';
                    $isDeleted = $random->getInt(1, 3) === 1;
                    $new = [...$event, 'amount' => $between(100, 60000), 'refund' => $between(0, 20000), 'months' => $between(1, 9)];
                    correctDocument($fixes[$event['kind']], $event['model'], $isDeleted ? null : $form($event['kind'], $new, $event['date']));
                    $event = $isDeleted ? [...$event, 'deleted' => true] : $new;
                    unset($event);
                } else {
                    $costs = array_keys(array_filter($units[$u]['events'], fn (array $event): bool => $event['kind'] === 'cost' && ! $event['deleted']));
                    if ($costs !== []) {
                        $kind = 'cost changed';
                        $event = &$units[$u]['events'][$costs[0]];
                        correctDocument(CorrectUnitCost::class, $event['model'], null);
                        $event['deleted'] = true;
                        unset($event);
                    }
                }
            }
            $done[$kind] = ($done[$kind] ?? 0) + 1;
        } catch (ValidationException) {
            unset($event);
            $units = $before;
            $done['refused'] = ($done['refused'] ?? 0) + 1;
        }
    }

    $plain = plainCngAccounts($units);
    $books = [
        'cash' => MoneyAccount::sole()->balance(), 'baki' => balanceOf(AccountCode::CustomerBaki), 'unearned' => balanceOf(AccountCode::UnearnedInterest),
        'stock' => balanceOf(AccountCode::CngStock), 'sales' => balanceOf(AccountCode::CngSales), 'cost' => balanceOf(AccountCode::CngCost),
        'interest' => balanceOf(AccountCode::InterestIncome), 'loss' => balanceOf(AccountCode::SettlementLoss), 'other' => balanceOf(AccountCode::OtherIncome),
    ];
    expect(array_map(fn (string $amount): int => (int) bcmul($amount, '100'), $books))->toBe($plain)
        ->and(app(AccountsChecker::class)->run())->toBe([])
        ->and($done['refused'] ?? 0)->toBeLessThan(90);

    foreach (['buy', 'sale', 'payment', 'sale changed'] as $kind) {
        expect($done[$kind] ?? 0)->toBeGreaterThan(2);
    }
})->with([1, 2, 3]);
