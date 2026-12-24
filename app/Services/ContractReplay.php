<?php

namespace App\Services;

use App\Enums\ContractStatus;
use App\Models\Contract;
use App\Models\ContractInstallment;
use App\Support\KistiSchedule;
use App\Support\Money;

/**
 * Goes through everything that happened on a contract in its original order, and saves what follows from it:
 * the kisti, the interest part of each payment, and whether the contract is still open.
 */
class ContractReplay
{
    public function __construct(private LedgerService $ledger) {}

    public function run(Contract $contract): void
    {
        $contract->refresh();
        $due = Money::add($contract->principal, $contract->interest_total);
        $rows = $contract->tenure_months === 0 ? [] : KistiSchedule::build($due, $contract->tenure_months, $contract->first_due_date);
        $lastDate = $contract->date;

        if ($contract->isCancelled()) {
            $contract->update(['status' => ContractStatus::Cancelled, 'closed_at' => null]);
        } else {
            $isClosed = Money::isZero($due);
            $contract->update([
                'status' => $isClosed ? ContractStatus::Closed : ContractStatus::Active,
                'closed_at' => $isClosed ? $lastDate : null,
            ]);
            $this->saveSchedule($contract, $rows);
        }

        $this->ledger->sync($contract);
    }

    /**
     * @param  list<array{number: int, due_date: string, amount: string}>  $rows
     */
    private function saveSchedule(Contract $contract, array $rows): void
    {
        $saved = $contract->installments->map(fn (ContractInstallment $row): array => ['number' => $row->number, 'due_date' => $row->due_date->toDateString(), 'amount' => $row->amount])->all();

        if ($saved !== $rows) {
            $contract->installments()->delete();
            $contract->installments()->insert(array_map(fn (array $row): array => [...$row, 'contract_id' => $contract->id], $rows));
            $contract->unsetRelation('installments');
        }
    }
}
