<?php

namespace App\Services;

use App\Enums\KistiState;
use App\Models\Contract;
use App\Models\ContractInstallment;
use App\Support\KistiSchedule;
use App\Support\Money;
use Illuminate\Support\Facades\DB;

/**
 * The only place that works out what is still owed on a contract.
 */
class ContractCalculator
{
    public function due(Contract $contract): string
    {
        return $this->sums([$contract->id])[$contract->id]['due'];
    }

    /**
     * Interest the customer has not paid yet.
     */
    public function interestRemaining(Contract $contract): string
    {
        return $this->sums([$contract->id])[$contract->id]['interest'];
    }

    /**
     * Due and remaining interest of many contracts in one query. Deleted and returned contracts owe nothing.
     *
     * @param  list<int>  $ids
     * @return array<int, array{due: string, interest: string, credits: string}> by contract id
     */
    public function sums(array $ids): array
    {
        return DB::table('contracts')->whereIn('contracts.id', $ids)
            ->selectRaw("contracts.id, case when status in ('active', 'closed') then principal + interest_total else 0 end as due, case when status in ('active', 'closed') then interest_total else 0 end as interest")
            ->get()->mapWithKeys(fn (object $row): array => [$row->id => ['due' => Money::add($row->due, '0'), 'interest' => Money::add($row->interest, '0'), 'credits' => '0.00']])->all();
    }

    /**
     * The kisti, each with what the money received so far covers.
     *
     * @return list<array{number: int, due_date: string, amount: string, covered: string, state: KistiState}>
     */
    public function schedule(Contract $contract): array
    {
        return KistiSchedule::cover(
            $contract->installments->map(fn (ContractInstallment $row): array => ['number' => $row->number, 'due_date' => $row->due_date->toDateString(), 'amount' => $row->amount])->all(),
            Money::sub($this->sums([$contract->id])[$contract->id]['credits'], $contract->schedule_base),
            today()->toImmutable(),
        );
    }
}
