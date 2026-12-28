<?php

namespace App\Services;

use App\Enums\ContractStatus;
use App\Enums\KistiState;
use App\Models\Contract;
use App\Models\ContractInstallment;
use App\Support\KistiSchedule;
use App\Support\Money;
use Illuminate\Database\Eloquent\Collection;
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
     * Due, remaining interest and money received of many contracts in one query. Deleted and returned contracts owe nothing.
     *
     * @param  list<int>|null  $ids  null for every contract
     * @return array<int, array{due: string, interest: string, credits: string, paid: string, waived: string, charged: string}> by contract id
     */
    public function sums(?array $ids): array
    {
        $payments = DB::table('customer_payments')->whereNull('cancelled_at')->when($ids !== null, fn ($query) => $query->whereIn('contract_id', $ids))
            ->groupBy('contract_id')->selectRaw('contract_id, sum(amount) as paid, sum(interest_part) as paid_interest');
        $adjustments = DB::table('contract_adjustments')->whereNull('cancelled_at')->when($ids !== null, fn ($query) => $query->whereIn('contract_id', $ids))
            ->groupBy('contract_id')->selectRaw("contract_id, coalesce(sum(amount) filter (where type = 'waiver'), 0) as waived, coalesce(sum(amount) filter (where type = 'charge'), 0) as charged, sum(interest_part) as waived_interest");

        return DB::table('contracts')->when($ids !== null, fn ($query) => $query->whereIn('contracts.id', $ids))
            ->leftJoinSub($payments, 'payments', 'payments.contract_id', '=', 'contracts.id')
            ->leftJoinSub($adjustments, 'adjustments', 'adjustments.contract_id', '=', 'contracts.id')
            ->selectRaw("contracts.id, status in ('active', 'closed') as counts,
                principal + interest_total + coalesce(charged, 0) - coalesce(paid, 0) - coalesce(waived, 0) as due,
                interest_total - coalesce(paid_interest, 0) - coalesce(waived_interest, 0) as interest,
                coalesce(paid, 0) as paid, coalesce(waived, 0) as waived, coalesce(charged, 0) as charged")
            ->get()->mapWithKeys(fn (object $row): array => [$row->id => [
                'due' => $row->counts ? Money::add($row->due, '0') : '0.00',
                'interest' => $row->counts ? Money::add($row->interest, '0') : '0.00',
                'credits' => Money::add($row->paid, $row->waived),
                'paid' => Money::add($row->paid, '0'),
                'waived' => Money::add($row->waived, '0'),
                'charged' => Money::add($row->charged, '0'),
            ]])->all();
    }

    /**
     * The kisti, each with what the money received so far covers. None when the contract was deleted or the CNG returned.
     *
     * @return list<array{number: int, due_date: string, amount: string, covered: string, state: KistiState}>
     */
    public function schedule(Contract $contract): array
    {
        return $this->positions(Contract::query()->whereKey($contract->id)->get())[$contract->id]['schedule'];
    }

    /**
     * Contracts that are not finished yet, with what a list needs.
     *
     * @return Collection<int, Contract>
     */
    public function open(): Collection
    {
        return Contract::query()->where('status', ContractStatus::Active)->with(['installments', 'customer'])->orderBy('id')->get();
    }

    /**
     * Open contracts with a kisti to collect today or from before, the longest waiting first.
     *
     * @return array<int, array{overdue: string, today: string, since: string}> by contract id
     */
    public function toCollect(): array
    {
        $contracts = Contract::query()->where('status', ContractStatus::Active)
            ->whereHas('installments', fn ($query) => $query->where('due_date', '<=', today()->toDateString()))->with('installments')->get();

        return collect($this->positions($contracts))
            ->filter(fn (array $position): bool => ! Money::isZero(Money::add($position['overdue'], $position['today'])))
            ->map(fn (array $position): array => [
                'overdue' => $position['overdue'],
                'today' => $position['today'],
                'since' => collect($position['schedule'])->first(fn (array $row): bool => $row['state'] !== KistiState::Paid)['due_date'],
            ])->sortBy('since')->all();
    }

    /**
     * Where each contract stands today.
     *
     * @param  Collection<int, Contract>  $contracts
     * @return array<int, array{due: string, interest: string, paid: string, waived: string, charged: string, schedule: list<array<string, mixed>>, overdue: string, today: string, next: ?array{date: string, amount: string}}>
     */
    public function positions(Collection $contracts): array
    {
        $contracts->loadMissing('installments');
        $sums = $this->sums($contracts->modelKeys());
        $today = today()->toImmutable();

        return $contracts->mapWithKeys(function (Contract $contract) use ($sums, $today): array {
            $sum = $sums[$contract->id];
            $rows = in_array($contract->status, [ContractStatus::Active, ContractStatus::Closed], true) ? KistiSchedule::cover(
                $contract->installments->map(fn (ContractInstallment $row): array => ['number' => $row->number, 'due_date' => $row->due_date->toDateString(), 'amount' => $row->amount])->all(),
                Money::sub($sum['credits'], $contract->schedule_base),
                $today,
            ) : [];
            $open = collect($rows)->reject(fn (array $row): bool => $row['state'] === KistiState::Paid);
            $left = fn (array $row): string => Money::sub($row['amount'], $row['covered']);
            $next = $open->first(fn (array $row): bool => $row['due_date'] > $today->toDateString());

            return [$contract->id => [
                'due' => $sum['due'], 'interest' => $sum['interest'], 'paid' => $sum['paid'], 'waived' => $sum['waived'], 'charged' => $sum['charged'],
                'schedule' => $rows,
                'overdue' => Money::sum($open->where('state', KistiState::Overdue)->map($left)),
                'today' => Money::sum($open->where('due_date', $today->toDateString())->map($left)),
                'next' => $next === null ? null : ['date' => $next['due_date'], 'amount' => $left($next)],
            ]];
        })->all();
    }

    /**
     * All kisti contracts together, without deleted and returned ones. The value less what was received and waived is what is due.
     *
     * @return array{active: int, completed: int, value: string, received: string, waived: string, due: string, overdue: string, ahead: string}
     */
    public function overview(): array
    {
        $contracts = DB::table('contracts')->whereIn('status', [ContractStatus::Active->value, ContractStatus::Closed->value])->where('tenure_months', '>', 0)
            ->get(['id', 'status', 'down_payment', 'principal', 'interest_total']);
        $sums = collect($this->sums($contracts->pluck('id')->all()));
        $down = Money::sum($contracts->pluck('down_payment'));
        $open = collect($this->positions(Contract::query()->findMany($contracts->where('status', ContractStatus::Active->value)->pluck('id'))));

        return [
            'active' => $open->count(),
            'completed' => $contracts->count() - $open->count(),
            'value' => Money::sum([$down, ...$contracts->pluck('principal'), ...$contracts->pluck('interest_total'), ...$sums->pluck('charged')]),
            'received' => Money::sum([$down, ...$sums->pluck('paid')]),
            'waived' => Money::sum($sums->pluck('waived')),
            'due' => Money::sum($sums->pluck('due')),
            'overdue' => Money::sum($open->pluck('overdue')),
            'ahead' => Money::sum($open->pluck('schedule')->collapse()->filter(fn (array $row): bool => KistiHistory::isAhead($row['due_date'], today()->toImmutable()))->pluck('covered')),
        ];
    }
}
