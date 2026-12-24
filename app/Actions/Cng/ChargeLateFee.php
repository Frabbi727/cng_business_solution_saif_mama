<?php

namespace App\Actions\Cng;

use App\Enums\AdjustmentType;
use App\Models\Contract;
use App\Models\ContractAdjustment;
use App\Models\ContractEvent;
use App\Support\Day;
use App\Support\Money;
use App\Support\Typed;

class ChargeLateFee extends ContractChange
{
    protected function read(array $data, Contract $contract, ?ContractEvent $existing, array $common): array
    {
        $amount = Money::parse(Typed::text($data['amount'] ?? null));
        $dueDate = Day::parse(Typed::text($data['due_date'] ?? null));

        return [['amount' => $amount, 'due_date' => $dueDate], [
            'amount' => $amount === null ? __('money.wrong_amount') : null,
            'due_date' => match (true) {
                $dueDate === null => __('money.wrong_date'),
                $common['date'] !== null && $dueDate->lessThan($common['date']) => __('cng.due_before_date'),
                default => null,
            },
        ]];
    }

    public function write(Contract $contract, array $clean, ?ContractEvent $existing = null): ContractEvent
    {
        $fee = $existing ?? new ContractAdjustment(['type' => AdjustmentType::Charge]);
        $this->save($fee, $contract, $clean);
        $this->contracts->run($contract);

        return $fee;
    }
}
