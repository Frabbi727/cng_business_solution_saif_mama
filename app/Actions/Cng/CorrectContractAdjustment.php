<?php

namespace App\Actions\Cng;

use App\Enums\AdjustmentType;
use App\Ledger\Document;
use App\Models\ContractAdjustment;
use App\Models\ContractEvent;
use Illuminate\Database\Eloquent\Model;

/**
 * Corrects a maf, a late fee, or a whole settlement with its payment.
 */
class CorrectContractAdjustment extends CorrectContractEvent
{
    protected function find(int $id): ContractAdjustment
    {
        return ContractAdjustment::query()->findOrFail($id);
    }

    /**
     * @param  ContractAdjustment  $event
     */
    protected function maker(ContractEvent $event): ContractChange
    {
        return app(match (true) {
            $event->settlement_id !== null => SettleContract::class,
            $event->type === AdjustmentType::Waiver => WaiveAmount::class,
            default => ChargeLateFee::class,
        });
    }

    /**
     * @param  ContractAdjustment  $document
     */
    protected function delete(Model&Document $document, string $reason): void
    {
        $payment = $document->settlementPayment();

        if ($payment !== null) {
            $payment->update($document->only(['cancelled_at', 'cancelled_by', 'cancel_reason']));
            $this->ledger->sync($payment);
        }

        parent::delete($document, $reason);
    }
}
