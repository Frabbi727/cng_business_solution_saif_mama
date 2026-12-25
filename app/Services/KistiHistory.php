<?php

namespace App\Services;

use App\Enums\AdjustmentType;
use App\Models\Contract;
use App\Models\ContractAdjustment;
use App\Models\ContractEvent;
use App\Models\ContractReschedule;
use App\Models\CustomerPayment;
use App\Support\KistiSchedule;
use App\Support\Money;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;

/**
 * Tells which kisti each payment covered. It only reads: ContractReplay owns the schedule and the money.
 */
class KistiHistory
{
    /**
     * "rows" is the schedule as it is now, "earlier" the ones that new dates replaced, "payments" what each payment covered.
     *
     * @param  Collection<int, Contract>  $contracts
     * @return array<int, array{rows: list<array<string, mixed>>, earlier: list<array{until: CarbonImmutable, rows: list<array<string, mixed>>}>, payments: array<int, list<array{number: int, due_date: string, amount: string, left: string, days_late: int, is_ahead: bool}>>}> by contract id
     */
    public function of(Collection $contracts): array
    {
        $events = Contract::eventsOf($contracts);

        return $contracts->mapWithKeys(fn (Contract $contract): array => [
            $contract->id => $this->read($contract, $events[$contract->id]->reject(fn (ContractEvent $event): bool => $event->isCancelled())),
        ])->all();
    }

    /**
     * Paid ahead means that the kisti falls due after the month in which the money came.
     */
    public static function isAhead(string $dueDate, CarbonImmutable $paidOn): bool
    {
        return $dueDate > $paidOn->endOfMonth()->toDateString();
    }

    /**
     * @param  iterable<int, ContractEvent>  $events
     * @return array<string, mixed>
     */
    private function read(Contract $contract, iterable $events): array
    {
        $due = Money::add($contract->principal, $contract->interest_total);
        $rows = $contract->tenure_months === 0 ? [] : KistiSchedule::build($due, $contract->tenure_months, $contract->first_due_date);
        $earlier = $payments = $credits = [];

        foreach ($events as $event) {
            if ($event instanceof ContractReschedule) {
                $earlier[] = ['until' => $event->date, 'rows' => $this->fill($rows, $credits, $payments)];
                [$rows, $credits] = [KistiSchedule::respread($due, $event->dates), []];
            } elseif ($event instanceof ContractAdjustment && $event->type === AdjustmentType::Charge) {
                $due = Money::add($due, $event->amount);
                $rows = KistiSchedule::withExtra($rows, $event->due_date->toDateString(), $event->amount);
            } elseif ($event instanceof CustomerPayment || $event instanceof ContractAdjustment) {
                $due = Money::sub($due, $event->amount);
                $credits[] = $event;
            }
        }

        return ['rows' => $this->fill($rows, $credits, $payments), 'earlier' => $earlier, 'payments' => $payments];
    }

    /**
     * @param  list<array{number: int, due_date: string, amount: string}>  $rows
     * @param  list<CustomerPayment|ContractAdjustment>  $credits
     * @param  array<int, list<array<string, mixed>>>  $payments  what each payment covered is added here
     * @return list<array{number: int, due_date: string, amount: string, covered: string, waived: string, collected_on: ?CarbonImmutable, days_late: int}>
     */
    private function fill(array $rows, array $credits, array &$payments): array
    {
        $rows = array_map(fn (array $row): array => [...$row, 'covered' => '0.00', 'waived' => '0.00', 'collected_on' => null, 'days_late' => 0], $rows);

        foreach ($credits as $credit) {
            foreach (KistiSchedule::fill($rows, $credit->amount) as $part) {
                $index = $part['number'] - 1;

                if ($credit instanceof ContractAdjustment) {
                    $rows[$index]['waived'] = Money::add($rows[$index]['waived'], $part['amount']);

                    continue;
                }

                $daysLate = max(0, (int) CarbonImmutable::parse($part['due_date'])->diffInDays($credit->date->toDateString()));
                $rows[$index]['collected_on'] = $credit->date;
                $rows[$index]['days_late'] = $daysLate;
                $payments[$credit->id][] = [...$part, 'days_late' => $daysLate, 'is_ahead' => self::isAhead($part['due_date'], $credit->date)];
            }
        }

        return $rows;
    }
}
