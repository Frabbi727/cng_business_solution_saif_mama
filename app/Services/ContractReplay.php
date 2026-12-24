<?php

namespace App\Services;

use App\Enums\AdjustmentType;
use App\Enums\ContractStatus;
use App\Models\Contract;
use App\Models\ContractAdjustment;
use App\Models\ContractEvent;
use App\Models\ContractInstallment;
use App\Models\ContractReschedule;
use App\Models\ContractReturn;
use App\Models\CustomerPayment;
use App\Support\KistiSchedule;
use App\Support\Money;
use Carbon\CarbonImmutable;
use Illuminate\Validation\ValidationException;

/**
 * Goes through everything that happened on a contract in its original order, and saves what follows from it:
 * the kisti, the interest part of each payment and maf, and whether the contract is still open.
 */
class ContractReplay
{
    private string $due;

    private string $interest;

    /** Payments and maf so far. */
    private string $credits;

    private string $scheduleBase;

    /** @var list<array{number: int, due_date: string, amount: string}> */
    private array $rows;

    private ContractStatus $status;

    private ?CarbonImmutable $closedAt;

    public function __construct(private LedgerService $ledger) {}

    /**
     * @throws ValidationException when an event no longer fits, such as a payment above the baki
     */
    public function run(Contract $contract): void
    {
        $contract->refresh()->load(Contract::entryRelations());

        if ($contract->isCancelled()) {
            $contract->update(['status' => ContractStatus::Cancelled, 'closed_at' => null]);
            $this->ledger->sync($contract);

            return;
        }

        $this->start($contract);
        $events = $contract->events()->reject(fn (ContractEvent $event): bool => $event->isCancelled());

        foreach ($events as $event) {
            $this->apply($event, $contract);
            $isPaidOff = Money::isZero($this->due) && $this->status !== ContractStatus::Returned;
            $this->closedAt = $isPaidOff ? ($this->closedAt ?? $event->date) : ($this->status === ContractStatus::Returned ? $event->date : null);
        }

        if ($this->status === ContractStatus::Active && Money::isZero($this->due)) {
            $this->status = ContractStatus::Closed;
        }

        $contract->update(['schedule_base' => $this->scheduleBase, 'status' => $this->status, 'closed_at' => $this->closedAt]);
        $this->saveSchedule($contract);
        $this->ledger->sync($contract);

        foreach ($events as $event) {
            $this->ledger->sync($event);
        }
    }

    private function start(Contract $contract): void
    {
        $this->due = Money::add($contract->principal, $contract->interest_total);
        $this->interest = $contract->interest_total;
        $this->credits = $this->scheduleBase = '0.00';
        $this->rows = $contract->tenure_months === 0 ? [] : KistiSchedule::build($this->due, $contract->tenure_months, $contract->first_due_date);
        $this->status = ContractStatus::Active;
        $this->closedAt = Money::isZero($this->due) ? $contract->date : null;
    }

    private function apply(ContractEvent $event, Contract $contract): void
    {
        // The customer of the sale may just have been corrected.
        $event->setRelation('contract', $contract);

        if ($event->date->lessThan($contract->date)) {
            throw ValidationException::withMessages(['date' => __('cng.event_before_sale', ['event' => $event->entryTitle(), 'date' => $event->date->format('d/m/Y')])]);
        }

        if ($this->status === ContractStatus::Returned) {
            throw ValidationException::withMessages(['item' => __('cng.nothing_after_return')]);
        }

        match (true) {
            $event instanceof CustomerPayment => $this->pay($event),
            $event instanceof ContractAdjustment => $event->type === AdjustmentType::Waiver ? $this->waive($event) : $this->charge($event),
            $event instanceof ContractReschedule => $this->reschedule($event),
            $event instanceof ContractReturn => $this->takeBack($event),
        };
    }

    private function pay(CustomerPayment $payment): void
    {
        $this->refuseAboveDue($payment, $payment->amount);
        $interestPart = Money::compare($payment->amount, $this->due) === 0 ? $this->interest : Money::share($payment->amount, $this->interest, $this->due);
        $payment->update(['interest_part' => $interestPart]);
        $this->take($payment->amount, $interestPart);
    }

    /**
     * The maf of a settlement is always what was owed and not received.
     */
    private function waive(ContractAdjustment $waiver): void
    {
        $amount = $waiver->settlement_id === null ? $waiver->amount : Money::sub($this->due, $waiver->settlementPayment()?->amount ?? '0.00');

        if (Money::compare($amount, '0') < 0) {
            $this->refuseAboveDue($waiver->settlementPayment(), Money::sub($this->due, $amount));
        }

        $this->refuseAboveDue($waiver, $amount);
        $interestPart = Money::compare($amount, $this->interest) < 0 ? $amount : $this->interest;
        $waiver->update(['amount' => $amount, 'interest_part' => $interestPart, 'loss_part' => Money::sub($amount, $interestPart)]);
        $this->take($amount, $interestPart);
    }

    private function take(string $amount, string $interestPart): void
    {
        $this->due = Money::sub($this->due, $amount);
        $this->interest = Money::sub($this->interest, $interestPart);
        $this->credits = Money::add($this->credits, $amount);
    }

    /**
     * A late fee is one more kisti on its own day.
     */
    private function charge(ContractAdjustment $fee): void
    {
        $this->due = Money::add($this->due, $fee->amount);
        $rows = collect([...$this->rows, ['number' => 0, 'due_date' => $fee->due_date->toDateString(), 'amount' => $fee->amount]])->sortBy('due_date')->values();
        $this->rows = $rows->map(fn (array $row, int $index): array => [...$row, 'number' => $index + 1])->all();
    }

    private function reschedule(ContractReschedule $reschedule): void
    {
        if (Money::isZero($this->due)) {
            throw ValidationException::withMessages(['item' => __('cng.nothing_owed_then', ['event' => $reschedule->entryTitle(), 'date' => $reschedule->date->format('d/m/Y')])]);
        }

        $this->rows = KistiSchedule::respread($this->due, $reschedule->dates);
        $this->scheduleBase = $this->credits;
    }

    private function takeBack(ContractReturn $return): void
    {
        $return->update(['due_before' => $this->due, 'interest_before' => $this->interest]);
        $this->due = $this->interest = '0.00';
        $this->status = ContractStatus::Returned;
    }

    private function refuseAboveDue(ContractEvent $event, string $amount): void
    {
        if (Money::compare($amount, $this->due) > 0) {
            throw ValidationException::withMessages(['item' => __('cng.above_baki_then', [
                'event' => $event->entryTitle(), 'date' => $event->date->format('d/m/Y'), 'amount' => Money::format($amount), 'due' => Money::format($this->due),
            ])]);
        }
    }

    private function saveSchedule(Contract $contract): void
    {
        $saved = $contract->installments()->get()->map(fn (ContractInstallment $row): array => ['number' => $row->number, 'due_date' => $row->due_date->toDateString(), 'amount' => $row->amount])->all();

        if ($saved !== $this->rows) {
            $contract->installments()->delete();
            ContractInstallment::query()->insert(array_map(fn (array $row): array => [...$row, 'contract_id' => $contract->id], $this->rows));
            $contract->unsetRelation('installments');
        }
    }
}
