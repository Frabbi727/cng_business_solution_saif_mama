<?php

namespace App\Actions\Cng;

use App\Models\Contract;
use App\Models\ContractEvent;
use App\Models\ContractReschedule;
use App\Support\Day;
use App\Support\Digits;
use App\Support\Typed;

/**
 * New kisti dates for what is owed now.
 */
class RescheduleContract extends ContractChange
{
    protected function read(array $data, Contract $contract, ?ContractEvent $existing, array $common): array
    {
        $typed = Digits::western(Typed::text($data['months'] ?? null));
        $months = preg_match('/^\d{1,3}$/D', $typed) === 1 && (int) $typed >= 1 && (int) $typed <= SellCng::MOST_MONTHS ? (int) $typed : null;
        $first = Day::parse(Typed::text($data['first_due_date'] ?? null));
        $dates = $months === null || $first === null ? [] : array_map(fn (int $month): string => $first->addMonthsNoOverflow($month)->toDateString(), range(0, $months - 1));

        return [['months' => $months, 'first_due_date' => $first, 'dates' => $dates], [
            'months' => $months === null ? __('cng.wrong_months', ['most' => SellCng::MOST_MONTHS]) : null,
            'first_due_date' => match (true) {
                $first === null => __('money.wrong_date'),
                $common['date'] !== null && $first->lessThan($common['date']) => __('cng.due_before_date'),
                $common['date'] !== null && $first->greaterThan($common['date']->addMonthsNoOverflow(12)) => __('cng.first_kisti_too_late'),
                default => null,
            },
        ]];
    }

    public function write(Contract $contract, array $clean, ?ContractEvent $existing = null): ContractEvent
    {
        $reschedule = $existing ?? new ContractReschedule;
        $this->save($reschedule, $contract, $clean);
        $this->contracts->run($contract);

        return $reschedule;
    }
}
