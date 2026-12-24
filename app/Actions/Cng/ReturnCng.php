<?php

namespace App\Actions\Cng;

use App\Enums\ContractStatus;
use App\Enums\PaymentPurpose;
use App\Models\Contract;
use App\Models\ContractEvent;
use App\Models\ContractReturn;
use App\Support\Money;
use App\Support\PaymentLines;
use App\Support\Typed;

/**
 * CNG ferot: the CNG comes back into stock at the value both agreed on, and the contract ends.
 */
class ReturnCng extends ContractChange
{
    protected function allowedOn(): array
    {
        return [ContractStatus::Active, ContractStatus::Closed];
    }

    protected function read(array $data, Contract $contract, ?ContractEvent $existing, array $common): array
    {
        $value = Money::parse(Typed::text($data['agreed_value'] ?? null));
        $typedRefund = Typed::text($data['refund'] ?? null);
        $refund = $typedRefund === '' ? '0.00' : Money::parseOrZero($typedRefund);

        return [['agreed_value' => $value, 'refund' => $refund], [
            'agreed_value' => $value === null ? __('money.wrong_amount') : null,
            'refund' => $refund === null ? __('money.wrong_amount') : null,
        ]];
    }

    protected function finish(array $values, array $data, ?ContractEvent $existing): array
    {
        return [...$values, 'lines' => PaymentLines::parse($data['lines'] ?? null, $values['refund'], 'lines', $existing?->paymentLines->pluck('money_account_id')->all() ?? [])];
    }

    public function write(Contract $contract, array $clean, ?ContractEvent $existing = null): ContractEvent
    {
        $return = $existing ?? new ContractReturn;
        $this->save($return, $contract, collect($clean)->except('lines')->all());
        $return->setLines(PaymentPurpose::Refund, $clean['lines']);
        $this->contracts->run($contract);
        $this->units->run($contract->unit()->firstOrFail());

        return $return;
    }
}
