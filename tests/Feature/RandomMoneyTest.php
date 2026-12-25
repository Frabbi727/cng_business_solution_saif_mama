<?php

use App\Actions\Money\CloseDay;
use App\Actions\Money\CorrectMoneyEntry;
use App\Actions\Money\DeleteMoneyEntry;
use App\Actions\Money\ReopenDay;
use App\Models\DayClose;
use App\Models\MoneyAccount;
use App\Models\MoneyEntry;
use App\Models\Operation;
use App\Models\User;
use App\Services\AccountsChecker;
use App\Services\DayCloseService;
use App\Support\Money;
use Carbon\CarbonImmutable;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * The balances worked out again from the documents alone: add each day's entries, and take the counted amount at a close.
 *
 * @return array<int, string>
 */
function plainBalances(): array
{
    $moves = [];
    foreach (MoneyEntry::whereNull('cancelled_at')->get() as $entry) {
        $isIn = in_array($entry->type->value, ['owner_in', 'deposit_back', 'other_income'], true);
        $moves[] = [$entry->date->toDateString(), 0, $entry->money_account_id, $isIn ? $entry->amount : Money::negate(Money::add($entry->amount, $entry->fee))];
        if ($entry->to_money_account_id) {
            $moves[] = [$entry->date->toDateString(), 0, $entry->to_money_account_id, $entry->amount];
        }
    }
    foreach (DayClose::whereNull('reopened_at')->with('counts')->get() as $close) {
        foreach ($close->counts as $count) {
            $moves[] = [$close->date->toDateString(), 1, $count->money_account_id, $count->counted];
        }
    }
    sort($moves);
    $balances = MoneyAccount::orderBy('id')->pluck('id')->mapWithKeys(fn (int $id) => [$id => '0.00'])->all();
    foreach ($moves as [, $isCount, $account, $amount]) {
        $balances[$account] = $isCount ? $amount : Money::add($balances[$account], $amount);
    }

    return $balances;
}

it('stays right through 200 mixed entries, corrections, deletions, closes and reopenings', function (int $seed) {
    $this->travelTo('2026-12-25 15:00:00');
    $this->actingAs(User::factory()->owner()->create());
    addMoneyAccount('bKash');
    addMoneyAccount('City', 'bank');
    $random = randomizer($seed);

    $accounts = MoneyAccount::orderBy('id')->pluck('id')->all();
    $pick = fn (array $items) => $items[$random->getInt(0, count($items) - 1)];
    $day = fn (): string => CarbonImmutable::parse('2026-11-25')->addDays($random->getInt(0, 30))->toDateString();
    $amount = fn (): string => $random->getInt(1, 5000).'.'.str_pad((string) $random->getInt(0, 99), 2, '0', STR_PAD_LEFT);
    $done = array_fill_keys(['record', 'correct', 'delete', 'close', 'reopen', 'refused'], 0);
    $seen = fn (): int => (int) Operation::max('id');

    for ($step = 0; $step < 200; $step++) {
        $chance = $random->getInt(1, 100);
        $entry = $chance > 45 && $chance <= 85 ? MoneyEntry::whereNull('cancelled_at')->orderBy('id')->get()->pipe(fn ($all) => $all->isEmpty() ? null : $all[$random->getInt(0, $all->count() - 1)]) : null;
        [$from, $to] = [$pick($accounts), $pick($accounts)];

        try {
            if ($chance <= 45 || ($chance <= 85 && $entry === null)) {
                $type = $pick(['owner_in', 'owner_in', 'owner_out', 'transfer', 'transfer', 'deposit_paid', 'deposit_back', 'other_income']);
                recordMoney($type, $amount(), ['date' => $day(), 'money_account_id' => $from, 'to_money_account_id' => $to, 'fee' => $pick(['', '5', '12.50'])]);
                $done['record']++;
            } elseif ($chance <= 70) {
                $form = ['date' => $day(), 'amount' => $amount(), 'money_account_id' => $from, 'to_money_account_id' => $to, 'fee' => $pick(['', '7'])];
                app(CorrectMoneyEntry::class)->handle((string) Str::uuid(), $seen(), $entry->id, $form, 'বদল');
                $done['correct']++;
            } elseif ($chance <= 85) {
                app(DeleteMoneyEntry::class)->handle((string) Str::uuid(), $seen(), $entry->id, 'মুছি');
                $done['delete']++;
            } elseif ($chance <= 94) {
                $latest = app(DayCloseService::class)->latest()?->date ?? CarbonImmutable::parse('2026-11-25');
                $counts = [$accounts[0] => $amount(), $accounts[1] => $pick(['', $amount()]), $accounts[2] => $pick(['', $amount()])];
                app(CloseDay::class)->handle((string) Str::uuid(), $seen(), $latest->addDays($random->getInt(1, 4))->toDateString(), $counts, true);
                $done['close']++;
            } elseif ($latest = app(DayCloseService::class)->latest()) {
                app(ReopenDay::class)->handle((string) Str::uuid(), $latest->id, true);
                $done['reopen']++;
            }
        } catch (ValidationException) {
            $done['refused']++;
        }
    }

    foreach (['record', 'correct', 'delete', 'close', 'reopen'] as $kind) {
        expect($done[$kind])->toBeGreaterThan(2);
    }
    $balances = MoneyAccount::with('account')->orderBy('id')->get()->mapWithKeys(fn ($account) => [$account->id => $account->balance()])->all();
    expect(app(AccountsChecker::class)->run())->toBe([])->and($balances)->toBe(plainBalances());
})->with([1, 2, 3]);
