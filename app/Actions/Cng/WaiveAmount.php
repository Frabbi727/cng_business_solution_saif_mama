<?php

namespace App\Actions\Cng;

use App\Enums\AdjustmentType;
use App\Models\Contract;
use App\Models\ContractAdjustment;
use App\Models\ContractEvent;
use App\Support\Money;
use App\Support\Typed;

/**
 * Maf on a contract that stays open.
 */
class WaiveAmount extends ContractChange
{
    protected function read(array $data, Contract $contract, ?ContractEvent $existing, array $common): array
    {
        $amount = Money::parse(Typed::text($data['amount'] ?? null));
        $due = $existing === null ? $this->calculator->due($contract) : null;

        return [['amount' => $amount], ['amount' => match (true) {
            $amount === null => __('money.wrong_amount'),
            $due !== null && Money::compare($amount, $due) > 0 => __('people.above_baki', ['due' => Money::format($due)]),
            default => null,
        }]];
    }

    public function write(Contract $contract, array $clean, ?ContractEvent $existing = null): ContractEvent
    {
        $waiver = $existing ?? new ContractAdjustment(['type' => AdjustmentType::Waiver]);
        $this->save($waiver, $contract, $clean);
        $this->contracts->run($contract);

        return $waiver;
    }
}
