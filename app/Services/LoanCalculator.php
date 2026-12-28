<?php

namespace App\Services;

use App\Enums\KistiState;
use App\Enums\LoanEntryType;
use App\Enums\LoanState;
use App\Models\Loan;
use App\Models\LoanEntry;
use App\Models\LoanPlan;
use App\Support\KistiSchedule;
use App\Support\LoanSchedule;
use App\Support\Money;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * What is owed on a loan, what is due next and how far its plan is. Always added up from the records.
 */
class LoanCalculator
{
    /**
     * Every loan with its details, the one that must be paid first on top.
     *
     * @return Collection<int, array{loan: Loan, details: array<string, mixed>}>
     */
    public function all(): Collection
    {
        return Loan::query()->listed()->with(['plan', 'standingEntries'])->orderBy('id')->get()->toBase()
            ->map(fn (Loan $loan): array => ['loan' => $loan, 'details' => $this->details($loan)])
            ->sortBy(fn (array $row): string => $row['details']['next']['due_date'] ?? '9')->values();
    }

    /**
     * Loans with something to pay today or since earlier.
     *
     * @return Collection<int, array{loan: Loan, due_date: string, amount: string}>
     */
    public function dueNow(): Collection
    {
        $today = today()->toDateString();

        return $this->all()->map(function (array $row) use ($today): array {
            $open = array_filter($row['details']['rows'], fn (array $installment): bool => $installment['due_date'] <= $today && $installment['state'] !== KistiState::Paid);
            $ends = $row['loan']->end_date?->toDateString();

            return [
                'loan' => $row['loan'],
                'due_date' => $ends ?? array_first($open)['due_date'] ?? '',
                'amount' => match (true) {
                    Money::isZero($row['details']['owed']) => '0.00',
                    $ends !== null => $ends <= $today ? $row['details']['owed'] : '0.00',
                    default => $this->toPay($row['loan'], $open, $row['details']['owed']),
                },
            ];
        })->reject(fn (array $row): bool => Money::isZero($row['amount']))->values();
    }

    /**
     * What comes after today: the next installment of each loan, or the day it ends. No date when money is owed without a plan.
     *
     * @return Collection<int, array{loan: Loan, due_date: ?string, amount: string}>
     */
    public function upcoming(): Collection
    {
        $today = today()->toDateString();

        return $this->all()->reject(fn (array $row): bool => Money::compare($row['details']['owed'], '0') <= 0)->map(function (array $row) use ($today): ?array {
            ['loan' => $loan, 'details' => $details] = $row;
            $open = array_filter($details['rows'], fn (array $installment): bool => $installment['state'] !== KistiState::Paid);
            $next = array_find($open, fn (array $installment): bool => $installment['due_date'] > $today);
            $ends = $loan->end_date?->toDateString();

            return match (true) {
                $ends !== null => $ends > $today ? ['loan' => $loan, 'due_date' => $ends, 'amount' => $details['owed']] : null,
                $next !== null => ['loan' => $loan, 'due_date' => $next['due_date'], 'amount' => $this->toPay($loan, [$next], $details['owed'])],
                $open === [] => ['loan' => $loan, 'due_date' => null, 'amount' => $details['owed']],
                default => null,
            };
        })->filter()->values();
    }

    /**
     * @return array{taken: string, repaid: string, waived: string, interest_paid: string, interest_added: string, interest: string, owed: string, was_running: bool,
     *     rows: list<array<string, mixed>>, next: ?array{due_date: string, left: string}, left_count: int, overdue: string, monthly: string, state: LoanState, fits: bool, can_take: ?string}
     */
    public function details(Loan $loan): array
    {
        $of = fn (LoanEntryType $type): Collection => $loan->standingEntries->where('type', $type)->toBase();
        $taken = Money::sum($of(LoanEntryType::Taken)->concat($of(LoanEntryType::Owed))->pluck('amount'));
        $added = Money::sum($of(LoanEntryType::Interest)->pluck('amount'));
        $paid = Money::sum($of(LoanEntryType::Repaid)->pluck('interest'));
        $owed = Money::sum($loan->standingEntries->map->owedChange());
        $isOwed = Money::compare($owed, '0') > 0;
        $rows = $loan->isCc() ? [] : $this->rows($loan, $loan->standingEntries);
        $open = array_values(array_filter($rows, fn (array $row): bool => $isOwed && $row['state'] !== KistiState::Paid));
        $late = array_filter($open, fn (array $row): bool => $row['state'] === KistiState::Overdue);
        $hasEnded = $isOwed && $loan->end_date !== null && $loan->end_date->toDateString() < today()->toDateString();
        $overdue = $hasEnded ? $owed : $this->toPay($loan, $late, $owed);
        $plan = $loan->plan;

        return [
            'taken' => $taken, 'repaid' => Money::sum($of(LoanEntryType::Repaid)->pluck('principal')), 'waived' => Money::sum($of(LoanEntryType::Waived)->pluck('amount')),
            'interest_paid' => $paid, 'interest_added' => $added, 'interest' => Money::add($paid, $added),
            'owed' => $owed, 'was_running' => $of(LoanEntryType::Owed)->isNotEmpty(),
            'rows' => $rows, 'next' => $open === [] ? null : ['due_date' => $open[0]['due_date'], 'left' => $this->toPay($loan, [$open[0]], $owed)],
            'left_count' => count($open), 'overdue' => $overdue,
            'monthly' => $open === [] || $plan->installments === 1 ? '0.00' : Money::share($plan->installment_amount, '1', (string) $plan->every_months),
            'state' => match (true) {
                ! Money::isZero($overdue) => LoanState::Overdue,
                // A CC can be used again until it is closed. A loan without entries has not begun.
                $isOwed || ($loan->isCc() ? $loan->closed_at === null : Money::isZero($taken)) => LoanState::Active,
                default => LoanState::Completed,
            },
            'fits' => ! $isOwed || $loan->isCc() || $plan === null || $this->fits($plan, $open, $owed),
            'can_take' => $loan->isCc() && $loan->approved_amount !== null ? $this->atLeastZero(Money::sub($loan->approved_amount, $owed)) : null,
        ];
    }

    /**
     * How a payment is divided when the lender did not say. Null when nothing can be suggested.
     *
     * @param  int|null  $without  an entry that is being corrected, so it does not count yet
     * @return array{principal: string, interest: string}|null
     */
    public function suggest(Loan $loan, string $amount, CarbonImmutable $day, ?int $without = null): ?array
    {
        $entries = $loan->standingEntries->where('id', '<>', $without);

        $owed = $this->atLeastZero(Money::sum($entries->map->owedChange()));

        // The interest the lender added is already a cost, so paying it back is principal.
        if ($this->hasInterestInOwed($loan)) {
            return ['principal' => Money::add(Money::compare($amount, $owed) > 0 ? $owed : $amount, '0'), 'interest' => '0.00'];
        }

        $rows = $loan->isCc() ? [] : $this->rows($loan, $entries);

        return $rows === [] ? null : LoanSchedule::suggest($rows, $amount, $day, $owed);
    }

    /**
     * Whether the interest is already in what is owed, so a payment is all principal. Installments have their own interest,
     * so one charge the bank added to such a loan does not change what is suggested.
     */
    public function hasInterestInOwed(Loan $loan): bool
    {
        return ($loan->isCc() || $loan->plan === null) && $loan->standingEntries->contains('type', LoanEntryType::Interest);
    }

    /**
     * The least that was owed at the end of any day. Below zero when more was paid back than was owed.
     */
    public function lowestOwed(Loan $loan): string
    {
        $owed = $lowest = '0.00';

        foreach ($loan->standingEntries()->get()->groupBy(fn (LoanEntry $entry): string => $entry->date->toDateString()) as $day) {
            $owed = Money::add($owed, Money::sum($day->map->owedChange()));
            $lowest = Money::compare($owed, $lowest) < 0 ? $owed : $lowest;
        }

        return $lowest;
    }

    /**
     * The rows of the plan with what the payments since its first day cover, the oldest first.
     *
     * @param  Collection<int, LoanEntry>  $entries
     * @return list<array<string, mixed>>
     */
    private function rows(Loan $loan, Collection $entries): array
    {
        if ($loan->plan === null) {
            return [];
        }

        $paid = $entries->where('type', LoanEntryType::Repaid)->filter(fn (LoanEntry $entry): bool => $entry->date->greaterThanOrEqualTo($loan->plan->starts_on));

        return KistiSchedule::cover($loan->plan->rows(), Money::sum($paid->pluck('amount')), today()->toImmutable());
    }

    /**
     * What to pay for these rows. After extra principal is paid the rows can ask for more than the loan still needs.
     *
     * @param  array<array-key, array<string, mixed>>  $rows
     */
    private function toPay(Loan $loan, array $rows, string $owed): string
    {
        $left = Money::sum(array_map(fn (array $row): string => Money::sub($row['amount'], $row['covered']), $rows));
        $interest = $this->hasInterestInOwed($loan) ? '0' : Money::sum(array_map(fn (array $row): string => $this->atLeastZero(Money::sub($row['interest'], $row['covered'])), $rows));
        $most = Money::add($owed, $interest);

        return Money::compare($left, $most) > 0 ? $most : $left;
    }

    /**
     * Whether the plan still pays off about what is owed. The lender divides each payment a little differently, so a tenth of an installment does not matter.
     * Without a rate the plan only guesses the interest, and real interest is higher at first. Then more may be owed, as long as the installments can still pay it.
     *
     * @param  list<array<string, mixed>>  $open
     */
    private function fits(LoanPlan $plan, array $open, string $owed): bool
    {
        if ($open === []) {
            return false;
        }

        $planned = Money::sum(array_map(fn (array $row): string => Money::sub($row['principal'], $this->atLeastZero(Money::sub($row['covered'], $row['interest']))), $open));
        $extra = Money::sub($planned, $owed);

        if ($plan->installments === 1) {
            return Money::isZero($extra);
        }

        $slack = Money::share($plan->installment_amount, '1', '10');
        $left = Money::sum(array_map(fn (array $row): string => Money::sub($row['amount'], $row['covered']), $open));
        $most = $plan->interest_rate === null ? Money::sub($left, $planned) : $slack;

        // One taka for each installment is what the lender may round away.
        return Money::compare($extra, $slack) < 0 && Money::compare(Money::negate($extra), Money::add($most, (string) $plan->installments)) <= 0;
    }

    private function atLeastZero(string $amount): string
    {
        return Money::compare($amount, '0') > 0 ? $amount : '0.00';
    }
}
