<?php

namespace App\Services;

use App\Enums\LendingState;
use App\Models\Lending;
use App\Support\Money;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * What came back on money lent, and what is still out. Always added up from the records.
 */
class LendingCalculator
{
    /**
     * A deleted lending has nothing out. When the rest was let go, no interest is expected any more either.
     *
     * @param  list<int>|null  $ids  null for every lending
     * @return array<int, array{back: string, interest: string, waived: string, left: string, interest_left: string}> by lending id
     */
    public function sums(?array $ids): array
    {
        $back = DB::table('lending_collections')->whereNull('cancelled_at')->when($ids !== null, fn ($query) => $query->whereIn('lending_id', $ids))
            ->groupBy('lending_id')->selectRaw('lending_id, sum(principal) as principal, sum(interest) as interest, sum(principal) filter (where is_waived) as waived');

        return DB::table('lendings')->when($ids !== null, fn ($query) => $query->whereIn('lendings.id', $ids))
            ->leftJoinSub($back, 'back', 'lending_id', '=', 'lendings.id')
            ->selectRaw(<<<'SQL'
                lendings.id, (coalesce(back.principal, 0) - coalesce(back.waived, 0))::text as back, coalesce(back.waived, 0)::text as waived, coalesce(back.interest, 0)::text as interest,
                (case when cancelled_at is null then lendings.amount - coalesce(back.principal, 0) else 0 end)::text as left_out,
                (case when cancelled_at is null and not (coalesce(back.waived, 0) > 0 and lendings.amount = back.principal) then greatest(lendings.interest - coalesce(back.interest, 0), 0) else 0 end)::text as interest_left
            SQL)->get()
            ->mapWithKeys(fn (object $row): array => [$row->id => [
                'back' => Money::add($row->back, '0'), 'interest' => Money::add($row->interest, '0'), 'waived' => Money::add($row->waived, '0'),
                'left' => Money::add($row->left_out, '0'), 'interest_left' => Money::add($row->interest_left, '0'),
            ]])->all();
    }

    /**
     * @param  array{left: string, waived: string}  $sums
     */
    public function state(Lending $lending, array $sums): LendingState
    {
        return match (true) {
            Money::compare($sums['left'], '0') <= 0 => Money::isZero($sums['waived']) ? LendingState::Returned : LendingState::Waived,
            $lending->return_date !== null && $lending->return_date->toDateString() < today()->toDateString() => LendingState::Overdue,
            default => LendingState::Out,
        };
    }

    /**
     * Lendings whose money should be back by today, the longest waiting first, each with its "left".
     *
     * @return Collection<int, array{lending: Lending, left: string}>
     */
    public function dueBack(): Collection
    {
        return $this->open()->filter(fn (array $row): bool => $row['lending']->return_date?->lessThanOrEqualTo(today()) ?? false)->values();
    }

    /**
     * Every lending with money still out, the first to come back on top and those without a date last.
     *
     * @return Collection<int, array{lending: Lending, left: string}>
     */
    public function open(): Collection
    {
        $lendings = Lending::query()->standing()->with('borrower')->orderBy('return_date')->orderBy('id')->get();
        $sums = $this->sums($lendings->modelKeys());

        return $lendings->toBase()->map(fn (Lending $lending): array => ['lending' => $lending, 'left' => $sums[$lending->id]['left']])
            ->reject(fn (array $row): bool => Money::isZero($row['left']))->values();
    }

    /**
     * How a payment is divided when nobody says otherwise: the interest in proportion, and all that is left of it with the last payment.
     *
     * @param  int|null  $without  a payment that is being corrected, so it does not count yet
     * @return array{principal: string, interest: string}
     */
    public function suggest(Lending $lending, string $amount, ?int $without = null): array
    {
        $sums = $this->sums([$lending->id])[$lending->id];

        if ($without !== null && ($old = $lending->collections()->standing()->find($without)) !== null) {
            $sums['left'] = Money::add($sums['left'], $old->principal);
            $agreedLeft = Money::sub($lending->interest, Money::sub($sums['interest'], $old->interest));
            $sums['interest_left'] = Money::compare($agreedLeft, '0') > 0 ? $agreedLeft : '0.00';
        }

        $all = Money::add($sums['left'], $sums['interest_left']);
        $interest = match (true) {
            Money::isZero($sums['interest_left']) => '0.00',
            Money::compare($amount, $all) >= 0 => $sums['interest_left'],
            default => Money::share($amount, $sums['interest_left'], $all),
        };

        $principal = Money::sub($amount, $interest);

        // With more than all that is left the parts stay below the amount: only the owner knows whether the rest is more interest or a typing mistake.
        return ['principal' => Money::compare($principal, $sums['left']) > 0 ? $sums['left'] : $principal, 'interest' => $interest];
    }

    /**
     * The sums of several lendings together.
     *
     * @param  iterable<Lending>  $lendings
     * @param  array<int, array{back: string, interest: string, waived: string, left: string, interest_left: string}>  $sums
     * @return array{lent: string, back: string, interest: string, waived: string, left: string, overdue: string}
     */
    public function totals(iterable $lendings, array $sums): array
    {
        $totals = ['lent' => '0.00', 'back' => '0.00', 'interest' => '0.00', 'waived' => '0.00', 'left' => '0.00', 'overdue' => '0.00'];

        foreach ($lendings as $lending) {
            $sum = $sums[$lending->id];
            $isOverdue = $this->state($lending, $sum) === LendingState::Overdue;

            foreach (['lent' => $lending->amount, 'back' => $sum['back'], 'interest' => $sum['interest'], 'waived' => $sum['waived'], 'left' => $sum['left'], 'overdue' => $isOverdue ? $sum['left'] : '0'] as $key => $amount) {
                $totals[$key] = Money::add($totals[$key], $amount);
            }
        }

        return $totals;
    }
}
