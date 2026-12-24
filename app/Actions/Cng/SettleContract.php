<?php

namespace App\Actions\Cng;

use App\Enums\AdjustmentType;
use App\Enums\PaymentPurpose;
use App\Models\Contract;
use App\Models\ContractAdjustment;
use App\Models\ContractEvent;
use App\Models\CustomerPayment;
use App\Services\LedgerService;
use App\Support\DocumentNumber;
use App\Support\Money;
use App\Support\PaymentLines;
use App\Support\Typed;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;

/**
 * Take what the customer gives, forgive the rest and close the contract. The maf comes before the payment.
 */
class SettleContract extends ContractChange
{
    /**
     * What a settlement would give up, for the owner to see before saving.
     *
     * @return array{maf: string, interest: string, loss: string}|null null when the amount does not leave anything to forgive
     */
    public function outcome(Contract $contract, string $received): ?array
    {
        $sums = $this->calculator->sums([$contract->id])[$contract->id];
        $maf = Money::sub($sums['due'], $received);

        if (Money::compare($maf, '0') <= 0) {
            return null;
        }

        $interest = Money::compare($maf, $sums['interest']) < 0 ? $maf : $sums['interest'];

        return ['maf' => $maf, 'interest' => $interest, 'loss' => Money::sub($maf, $interest)];
    }

    protected function read(array $data, Contract $contract, ?ContractEvent $existing, array $common): array
    {
        $received = Money::parseOrZero(Typed::text($data['received'] ?? null));

        return [['received' => $received], ['received' => match (true) {
            $received === null => __('money.wrong_amount'),
            $existing === null && $this->outcome($contract, $received) === null => __('cng.nothing_to_forgive'),
            default => null,
        }]];
    }

    protected function finish(array $values, array $data, ?ContractEvent $existing): array
    {
        $used = $existing instanceof ContractAdjustment ? $existing->settlementPayment()?->paymentLines->pluck('money_account_id')->all() : null;

        return [...$values, 'lines' => PaymentLines::parse($data['lines'] ?? null, $values['received'], 'lines', $used ?? [])];
    }

    public function write(Contract $contract, array $clean, ?ContractEvent $existing = null): ContractEvent
    {
        $common = ['date' => $clean['date'], 'note' => $clean['note']];
        // ContractReplay sets the real maf.
        $waiver = $existing ?? new ContractAdjustment(['type' => AdjustmentType::Waiver, 'amount' => '0.00', 'settlement_id' => (string) Str::uuid()]);
        $this->save($waiver, $contract, $common);
        $payment = $waiver->settlementPayment();

        if (Money::isZero($clean['received'])) {
            if ($payment !== null) {
                $payment->update(['cancelled_at' => now(), 'cancelled_by' => Auth::id(), 'cancel_reason' => $clean['note']]);
                app(LedgerService::class)->sync($payment);
            }
        } else {
            $payment ??= new CustomerPayment([
                'receipt_no' => DocumentNumber::next(CustomerPayment::class, 'receipt_no', 'R'),
                'operation_id' => $this->operations->current()->id,
                'settlement_id' => $waiver->settlement_id,
            ]);
            $this->save($payment, $contract, [...$common, 'amount' => $clean['received']]);
            $payment->setLines(PaymentPurpose::Payment, $clean['lines']);
        }

        $this->contracts->run($contract);

        return $waiver;
    }
}
