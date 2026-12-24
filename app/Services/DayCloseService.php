<?php

namespace App\Services;

use App\Enums\LogAction;
use App\Enums\MoneyAccountType;
use App\Models\DayClose;
use App\Models\DayCloseCount;
use App\Models\MoneyAccount;
use App\Models\User;
use App\Support\Day;
use App\Support\Money;
use App\Support\Typed;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Validation\ValidationException;

/**
 * The rules of closing a day, and keeping closed days right when something before them is corrected.
 */
class DayCloseService
{
    public function __construct(private LedgerService $ledger, private ActivityLogger $logger) {}

    public function latest(): ?DayClose
    {
        return DayClose::query()->standing()->orderByDesc('date')->first();
    }

    /**
     * What should be in the account at the end of the day, before that day's own difference.
     */
    public function expected(MoneyAccount $account, CarbonImmutable $date): string
    {
        $own = DayCloseCount::query()->where('money_account_id', $account->id)
            ->whereHas('dayClose', fn ($close) => $close->standing()->where('date', $date->toDateString()))
            ->value('difference');

        return Money::sub($account->balance($date), $own ?? '0');
    }

    /**
     * Why this day cannot be closed, or null when it can.
     */
    public function problemWith(?CarbonImmutable $date): ?string
    {
        $latest = $this->latest()?->date;

        return match (true) {
            $date === null => __('money.wrong_date'),
            $date->isFuture() => __('money.future_date'),
            $latest !== null && $date->equalTo($latest) => __('money.day_already_closed'),
            $latest !== null && $date->lessThan($latest) => __('money.later_day_closed', ['date' => $latest->format('d/m/Y')]),
            default => null,
        };
    }

    /**
     * Check a typed count and compare it with what is expected.
     *
     * @param  array<int|string, mixed>  $typed  counted amounts by money account id
     * @return list<array{money_account_id: int, name: string, expected: string, counted: string, difference: string}>
     *
     * @throws ValidationException
     */
    public function compare(string $date, array $typed): array
    {
        $day = Day::parse($date);
        $problem = $this->problemWith($day);

        if ($problem !== null) {
            throw ValidationException::withMessages(['date' => $problem]);
        }

        $rows = $errors = [];

        foreach (MoneyAccount::inUse()->with('account')->orderBy('id')->get() as $account) {
            $text = Typed::text($typed[$account->id] ?? null);

            if ($text === '' && $account->type !== MoneyAccountType::Cash) {
                continue;
            }

            $counted = Money::parseOrZero($text);

            if ($counted === null) {
                $errors["counts.{$account->id}"] = __($text === '' ? 'money.count_cash' : 'money.wrong_amount');

                continue;
            }

            $expected = $this->expected($account, $day);
            $rows[] = [
                'money_account_id' => $account->id, 'name' => $account->name,
                'expected' => $expected, 'counted' => $counted, 'difference' => Money::sub($counted, $expected),
            ];
        }

        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }

        return $rows;
    }

    /**
     * What each count of these closes should expect, from the books as they are now.
     *
     * @param  Collection<int, DayClose>  $closes
     * @return array<int, string> by count id
     */
    public function expectedFor(Collection $closes): array
    {
        $closes->loadMissing('counts.moneyAccount.account');
        $counts = $closes->flatMap(fn (DayClose $close): Collection => $close->counts);
        $balances = $this->ledger->balancesOn(
            $counts->map(fn (DayCloseCount $count): int => $count->moneyAccount->account_id)->unique()->values()->all(),
            $closes->map(fn (DayClose $close): string => $close->date->toDateString())->all(),
        );
        $expected = [];

        foreach ($closes as $close) {
            foreach ($close->counts as $count) {
                $balance = $balances[$count->moneyAccount->account_id][$close->date->toDateString()];
                $expected[$count->id] = Money::sub($balance, $count->difference);
            }
        }

        return $expected;
    }

    /**
     * Bring closed days up to date after something on or after this date was posted or corrected.
     *
     * The counted amount stays, so only the first close that counted a changed account gets a new difference.
     */
    public function recalculateFrom(CarbonImmutable $date): void
    {
        $closes = DayClose::query()->standing()->where('date', '>=', $date->toDateString())->orderBy('date')->get();
        $expectedNow = $this->expectedFor($closes);
        /** @var array<int, string> $moved how much each account changed through the closes corrected so far */
        $moved = [];

        foreach ($closes as $close) {
            $before = $close->logCounts();
            $changed = false;

            foreach ($close->counts as $count) {
                $expected = Money::add($expectedNow[$count->id], $moved[$count->money_account_id] ?? '0');

                if (Money::compare($expected, $count->expected) !== 0) {
                    $difference = Money::sub($count->counted, $expected);
                    $moved[$count->money_account_id] = Money::add($moved[$count->money_account_id] ?? '0', Money::sub($difference, $count->difference));
                    $count->update(['expected' => $expected, 'difference' => $difference]);
                    $changed = true;
                }
            }

            if (! $changed) {
                continue;
            }

            $this->ledger->sync($close);
            $close->update(['corrected_at' => now()]);
            $this->logger->record(
                LogAction::Updated, $close, 'log.day_close.corrected', ['date' => $close->date->format('d/m/Y')],
                ['counts' => $before], ['counts' => $close->logCounts()],
            );
        }
    }

    /**
     * A salesman writes only on today, and only while it is open. The owner may write on any day.
     *
     * @throws ValidationException
     */
    public function refuseIfClosed(User $user, CarbonImmutable $date): void
    {
        if ($user->isOwner()) {
            return;
        }

        if (! $date->isToday()) {
            throw ValidationException::withMessages(['date' => __('money.only_today')]);
        }

        if ($this->isClosed($date)) {
            throw ValidationException::withMessages(['date' => __('money.day_is_closed')]);
        }
    }

    /**
     * Whether trading on this day has ended. A close also covers the days before it.
     */
    public function isClosed(CarbonImmutable $date): bool
    {
        return DayClose::query()->standing()->where('date', '>=', $date->toDateString())->exists();
    }
}
