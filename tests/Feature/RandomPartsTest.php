<?php

use App\Actions\Customers\CorrectCustomerPayment;
use App\Actions\Parts\CorrectPartAdjustment;
use App\Actions\Parts\CorrectPartReturn;
use App\Actions\Parts\CorrectPartSale;
use App\Actions\Parts\CorrectPartSaleWaiver;
use App\Actions\Parts\CorrectPartsPurchase;
use App\Actions\Parts\CorrectSupplierReturn;
use App\Actions\Parts\ReturnToSupplier;
use App\Enums\AccountCode;
use App\Models\ChargeType;
use App\Models\Customer;
use App\Models\MoneyAccount;
use App\Models\Part;
use App\Models\Supplier;
use App\Models\User;
use App\Services\AccountsChecker;
use Carbon\CarbonImmutable;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * The same shop worked out in whole paisa and pieces, from the list of what happened and nothing else.
 *
 * @param  array<int, array<string, mixed>>  $events  in the order they were first entered
 * @return array{sums: array<string, int>, qty: array<int, int>, value: array<int, int>}
 */
function plainPartsAccounts(array $events, int $parts): array
{
    $share = fn (int $amount, int $part, int $whole): int => $whole === 0 ? 0 : intdiv(2 * $amount * $part + $whole, 2 * $whole);
    $sum = ['cash' => 0, 'baki' => 0, 'sales' => 0, 'discount' => 0, 'cost' => 0, 'loss' => 0, 'forgiven' => 0, 'dena' => 0, 'charges' => 0, 'advance' => 0];
    $live = array_filter($events, fn (array $event): bool => ! $event['deleted']);

    foreach ($live as $event) {
        $of = isset($event['sale']) ? $events[$event['sale']] : $event;
        $gross = $event['kind'] === 'sale' ? $event['qty'] * $event['price'] : 0;
        $sum['cash'] += match ($event['kind']) {
            'buy' => -$event['total'],
            'sale' => $event['paid'] + $event['kept'],
            'payment' => $event['paid'],
            'return' => -$event['refund'],
            'to supplier' => $event['refund'],
            default => 0,
        };
        $sum['baki'] += match ($event['kind']) {
            'sale' => $gross - $event['discount'] + $event['charge'] - $event['paid'] - $event['used'],
            'payment', 'maf' => -$event['paid'],
            'return' => $event['refund'] - $event['value'],
            default => 0,
        };
        $sum['dena'] += $event['kind'] === 'to supplier' ? $event['refund'] - $event['value'] : 0;
        $sum['advance'] += $event['kind'] === 'sale' ? $event['kept'] - $event['used'] : 0;
        $sum['charges'] += $event['kind'] === 'sale' ? $event['charge'] : 0;
        $sum['sales'] += $gross;
        $sum['discount'] += $event['kind'] === 'sale' ? $of['discount'] : 0;
        $sum['forgiven'] += $event['kind'] === 'maf' ? $event['paid'] : 0;
    }

    [$qtys, $values] = [array_fill(0, $parts, 0), array_fill(0, $parts, 0)];

    for ($part = 0; $part < $parts; $part++) {
        $mine = array_filter($live, fn (array $event): bool => ($event['part'] ?? null) === $part);
        uksort($mine, fn (int $a, int $b): int => [$mine[$a]['date'], $a] <=> [$mine[$b]['date'], $b]);
        [$qty, $value, $knownQty, $knownValue, $costs, $back] = [0, 0, 0, 0, [], []];

        foreach ($mine as $id => $event) {
            $take = fn (int $some): int => $some === $qty ? $value : $share($value, $some, $qty);

            if ($event['kind'] === 'buy') {
                [$change, $worth] = [$event['qty'], $event['total']];
            } elseif ($event['kind'] === 'sale') {
                $costs[$id] = $take($event['qty']);
                $sum['cost'] += $costs[$id];
                [$change, $worth] = [-$event['qty'], -$costs[$id]];
            } elseif ($event['kind'] === 'return') {
                $sale = $events[$event['sale']];
                $before = $back[$event['sale']] ?? 0;
                $after = $back[$event['sale']] = $before + $event['qty'];
                $portion = fn (int $amount): int => $share($amount, $after, $sale['qty']) - $share($amount, $before, $sale['qty']);
                $sum['discount'] -= $portion($sale['discount']);
                $sum['sales'] -= $event['value'] + $portion($sale['discount']);
                [$change, $worth] = $event['back'] ? [$event['qty'], $portion($costs[$event['sale']])] : [0, 0];
                $sum['cost'] -= $worth;
            } elseif ($event['kind'] === 'to supplier') {
                [$change, $worth] = [-$event['qty'], -$take($event['qty'])];
                $sum['loss'] -= $worth + $event['value'];
            } else {
                $change = $event['kind'] === 'count' ? $event['qty'] - $qty : -$event['qty'];
                $worth = $change < 0 ? -$take(-$change) : $share($knownValue, $change, $knownQty);
                $sum['loss'] -= $worth;
            }

            $qty += $change;
            $value += $worth;
            expect($qty)->toBeGreaterThanOrEqual(0);

            if ($qty > 0) {
                [$knownQty, $knownValue] = [$qty, $value];
            }
        }

        [$qtys[$part], $values[$part]] = [$qty, $value];
    }

    return ['sums' => [...$sum, 'stock' => array_sum($values)], 'qty' => $qtys, 'value' => $values];
}

it('matches a plain calculation through 150 mixed steps', function (int $seed) {
    $this->travelTo('2026-12-01 11:00:00');
    $this->actingAs(User::factory()->owner()->create());
    $random = randomizer($seed);
    $parts = Part::factory()->count(2)->create()->all();
    $customer = Customer::factory()->create();
    $taka = fn (int $paisa): string => intdiv($paisa, 100).'.'.str_pad((string) ($paisa % 100), 2, '0', STR_PAD_LEFT);
    $line = [['money_account_id' => MoneyAccount::sole()->id, 'amount' => '']];
    $between = fn (int $from, int $to): int => $random->getInt($from, max($from, $to));
    $events = $done = [];
    $purchase = fn (array $event): array => partsPurchaseForm([partRow($parts[$event['part']], (string) $event['qty'], $taka($event['total']))], ['date' => $event['date'], 'paid_now' => $taka($event['total'])]);
    $chargeType = ChargeType::query()->value('id');
    $saleForm = fn (array $event): array => partSaleForm([saleRow($parts[$event['part']], (string) $event['qty'], $taka($event['price']))], [
        'date' => $event['date'], 'customer_id' => $event['walkIn'] ? '' : (string) $customer->id, 'discount_type' => 'flat', 'discount_value' => $taka($event['discount']), 'paid_now' => $taka($event['paid']),
        'advance_used' => $taka($event['used']), 'advance_kept' => $taka($event['kept']),
        'charges' => $event['charge'] === 0 ? [] : [['charge_type_id' => (string) $chargeType, 'amount' => $taka($event['charge'])]],
    ]);
    // Its own numbers, so the other steps stay as they were.
    $advances = randomizer($seed + 100);
    $terms = function (int $qty) use ($between, $advances): array {
        [$price, $isWalkIn] = [$between(1000, 90000), $between(1, 4) === 1];
        $discount = $between(0, intdiv($qty * $price, 3));
        $charge = $between(0, 1) * $between(100, 20000);
        $total = $qty * $price - $discount + $charge;

        $paid = $isWalkIn ? $total : $between(0, $total);
        $advance = $isWalkIn ? 'none' : ['keep', 'use', 'none'][$advances->getInt(0, 2)];
        $paid = $advance === 'keep' ? $total : $paid;

        return [
            'qty' => $qty, 'price' => $price, 'discount' => $discount, 'charge' => $charge, 'walkIn' => $isWalkIn, 'paid' => $paid,
            'kept' => $advance === 'keep' ? $advances->getInt(100, 40000) : 0,
            'used' => $advance === 'use' ? $advances->getInt(0, min(15000, $total - $paid)) : 0,
        ];
    };
    // What a return gives back in money, from what happened to its sale so far.
    $refund = function (int $sale, int $value, ?int $except = null) use (&$events): int {
        $due = $events[$sale]['qty'] * $events[$sale]['price'] - $events[$sale]['discount'] + $events[$sale]['charge'] - $events[$sale]['paid'] - $events[$sale]['used'];

        foreach ($events as $id => $event) {
            if (($event['sale'] ?? null) === $sale && ! $event['deleted'] && $id !== $except) {
                $due += $event['kind'] === 'return' ? $event['refund'] - $event['value'] : -$event['paid'];
            }
        }

        return max(0, $value - $due);
    };
    $paymentForm = fn (array $event): array => ['date' => $event['date'], 'amount' => $taka($event['paid']), 'reason' => 'k', 'note' => '', 'lines' => $line];
    $returnForm = function (array $event) use (&$events, $parts, $taka): array {
        return partReturnForm($events[$event['sale']]['model'], [returnRow($parts[$event['part']], (string) $event['qty'], $taka($event['value']), $event['back'])], ['date' => $event['date']]);
    };
    $supplier = Supplier::factory()->create();
    $backForm = fn (array $event): array => [
        'date' => $event['date'], 'supplier_id' => (string) $supplier->id, 'refund' => $taka($event['refund']), 'lines' => $line, 'note' => '',
        'items' => [['part_id' => (string) $parts[$event['part']]->id, 'qty' => (string) $event['qty'], 'value' => $taka($event['value'])]],
    ];
    $fixes = [
        'to supplier' => CorrectSupplierReturn::class,
        'buy' => CorrectPartsPurchase::class, 'sale' => CorrectPartSale::class, 'payment' => CorrectCustomerPayment::class, 'maf' => CorrectPartSaleWaiver::class,
        'return' => CorrectPartReturn::class, 'count' => CorrectPartAdjustment::class, 'damage' => CorrectPartAdjustment::class,
    ];

    for ($turn = 0; $turn < 150; $turn++) {
        $this->travelTo(now()->addHours(5));
        $today = today()->toDateString();
        $someDay = CarbonImmutable::today()->subDays($between(0, 3) === 0 ? $between(1, 5) : 0)->toDateString();
        $chance = $between(1, 100);
        $part = $between(0, 1);
        $before = $events;
        $sales = array_keys(array_filter($events, fn (array $event): bool => $event['kind'] === 'sale' && ! $event['deleted']));
        $open = array_keys(array_filter($events, fn (array $event): bool => ! $event['deleted']));
        $kind = 'none';

        try {
            if ($chance <= 18 || $open === []) {
                $kind = 'buy';
                $event = ['kind' => $kind, 'part' => $part, 'qty' => $between(1, 40), 'total' => $between(1000, 900000), 'date' => $someDay, 'deleted' => false];
                $events[] = [...$event, 'model' => buyParts([partRow($parts[$part], (string) $event['qty'], $taka($event['total']))], ['date' => $someDay, 'paid_now' => $taka($event['total'])])];
            } elseif ($chance <= 42) {
                $kind = 'sale';
                $event = ['kind' => $kind, 'part' => $part, 'date' => $someDay, 'deleted' => false, ...$terms($between(1, 12))];
                $form = $saleForm($event);
                $events[] = [...$event, 'model' => sellParts($form['items'], $form)];
            } elseif ($chance <= 50) {
                $kind = $between(0, 1) === 0 ? 'count' : 'damage';
                $event = ['kind' => $kind, 'part' => $part, 'qty' => $between($kind === 'count' ? 0 : 1, $kind === 'count' ? 40 : 4), 'date' => $someDay, 'deleted' => false];
                $events[] = [...$event, 'model' => adjustStock($parts[$part], $kind, (string) $event['qty'], ['date' => $someDay])];
            } elseif ($chance <= 56) {
                $kind = 'to supplier';
                $value = $between(100, 90000);
                $event = ['kind' => $kind, 'part' => $part, 'qty' => $between(1, 8), 'value' => $value, 'refund' => $between(0, $value), 'date' => $someDay, 'deleted' => false];
                $events[] = [...$event, 'model' => app(ReturnToSupplier::class)->handle((string) Str::uuid(), $backForm($event))];
            } elseif ($chance <= 76 && $sales !== []) {
                $sale = $sales[$between(0, count($sales) - 1)];
                $kind = $events[$sale]['walkIn'] ? 'return' : ['payment', 'maf', 'return', 'return'][$between(0, 3)];

                if ($kind === 'return') {
                    $qty = $between(1, $events[$sale]['qty']);
                    $value = $between(0, $qty * $events[$sale]['price']);
                    $event = ['kind' => $kind, 'sale' => $sale, 'part' => $events[$sale]['part'], 'qty' => $qty, 'value' => $value, 'refund' => $refund($sale, $value), 'back' => $between(0, 2) > 0, 'date' => $today, 'deleted' => false];
                    $form = $returnForm($event);
                    $events[] = [...$event, 'model' => returnParts($events[$sale]['model'], $form['items'], $form)];
                } else {
                    $event = ['kind' => $kind, 'sale' => $sale, 'paid' => $between(100, 60000), 'date' => $today, 'deleted' => false];
                    $model = $events[$sale]['model']->fresh();
                    $events[] = [...$event, 'model' => $kind === 'maf' ? waiveParts($model, $taka($event['paid'])) : receivePartsBaki($model, $taka($event['paid']))];
                }
            } else {
                $id = $open[$between(0, count($open) - 1)];
                $event = $events[$id];
                $isDeleted = $between(1, 3) === 1;
                $new = [...$event, ...match ($event['kind']) {
                    'buy' => ['qty' => $between(1, 40), 'total' => $between(1000, 900000), 'part' => $part],
                    'sale' => $terms($between(1, 12)),
                    'return' => ['qty' => $between(1, $events[$event['sale']]['qty']), 'value' => $value = $between(0, 50000), 'refund' => $refund($event['sale'], $value, $id)],
                    'count', 'damage' => ['qty' => $between(1, 15)],
                    'to supplier' => ['qty' => $between(1, 8), 'value' => $value = $between(100, 90000), 'refund' => $between(0, $value)],
                    default => ['paid' => $between(100, 60000)],
                }];
                $kind = $event['kind'].($isDeleted ? ' deleted' : ' changed');
                correctDocument($fixes[$event['kind']], $event['model'], $isDeleted ? null : match ($event['kind']) {
                    'buy' => [...$purchase($new), 'supplier_id' => $event['model']->supplier_id],
                    'sale' => $saleForm($new),
                    'return' => $returnForm($new),
                    'to supplier' => $backForm($new),
                    'count', 'damage' => ['date' => $event['date'], 'part_id' => (string) $parts[$event['part']]->id, 'kind' => $event['kind'], 'qty' => (string) $new['qty'], 'note' => ''],
                    default => $paymentForm($new),
                });
                $events[$id] = $isDeleted ? [...$event, 'deleted' => true] : $new;

                if ($isDeleted && $event['kind'] === 'sale') {
                    // Its payments and maf went with it.
                    foreach ($events as $other => $linked) {
                        $events[$other]['deleted'] = $linked['deleted'] || ($linked['sale'] ?? null) === $id;
                    }
                }
            }
            $done[$kind] = ($done[$kind] ?? 0) + 1;
        } catch (ValidationException) {
            $events = $before;
            $done['refused'] = ($done['refused'] ?? 0) + 1;
        }
    }

    $plain = plainPartsAccounts($events, 2);
    $paisa = fn (string $amount): int => (int) bcmul($amount, '100');
    $books = array_map($paisa, [
        'cash' => MoneyAccount::sole()->balance(), 'baki' => balanceOf(AccountCode::CustomerBaki), 'sales' => balanceOf(AccountCode::PartsSales),
        'discount' => balanceOf(AccountCode::DiscountGiven), 'cost' => balanceOf(AccountCode::PartsCost), 'loss' => balanceOf(AccountCode::StockLoss),
        'forgiven' => balanceOf(AccountCode::SettlementLoss), 'dena' => balanceOf(AccountCode::SupplierDena), 'charges' => balanceOf(AccountCode::ExtraCharges), 'advance' => balanceOf(AccountCode::CustomerAdvance), 'stock' => balanceOf(AccountCode::PartsStock),
    ]);
    $signs = ['sales' => 1, 'discount' => $books['discount'] < 0 ? -1 : 1];
    expect(array_map(fn (int $amount, string $key): int => $amount * ($signs[$key] ?? 1), $books, array_keys($books)))->toBe(array_values($plain['sums']))
        ->and(array_map(fn (Part $part): int => (int) $part->fresh()->qty_on_hand, $parts))->toBe($plain['qty'])
        ->and(array_map(fn (Part $part): int => $paisa($part->fresh()->stock_value), $parts))->toBe($plain['value'])
        ->and(app(AccountsChecker::class)->run())->toBe([])
        ->and($done['refused'] ?? 0)->toBeLessThan(90);

    $sales = array_filter($events, fn (array $event): bool => $event['kind'] === 'sale' && ! $event['deleted']);
    expect(array_sum(array_column($sales, 'kept')))->toBeGreaterThan(0)->and(array_sum(array_column($sales, 'used')))->toBeGreaterThan(0);

    foreach (['buy', 'sale', 'return', 'to supplier', 'sale changed', 'buy changed'] as $kind) {
        expect($done[$kind] ?? 0)->toBeGreaterThan(1);
    }
})->with([1, 3, 4]);
