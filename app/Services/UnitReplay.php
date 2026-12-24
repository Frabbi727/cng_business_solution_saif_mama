<?php

namespace App\Services;

use App\Enums\UnitStatus;
use App\Models\CngUnit;
use App\Models\CngUnitCost;
use App\Models\Contract;
use App\Models\ContractReturn;
use App\Support\Money;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

/**
 * Goes through everything that happened to a CNG by day, and within a day in its original order, and saves what follows from it:
 * what it cost, whether it is in stock, and the cost of each sale.
 */
class UnitReplay
{
    public function __construct(private LedgerService $ledger) {}

    /**
     * @throws ValidationException when the days contradict each other
     */
    public function run(CngUnit $unit): void
    {
        if ($unit->status === UnitStatus::Cancelled) {
            return;
        }

        $cost = Money::add($unit->purchase_price, $unit->extra_share);
        $status = UnitStatus::InStock;
        $notBefore = $unit->purchase?->date;
        $latest = $notBefore;

        foreach ($this->events($unit) as $event) {
            $isSale = $event instanceof Contract;
            $this->refuseWrongDay($event->date, $isSale ? $latest : $notBefore);

            if ($event instanceof ContractReturn) {
                $cost = $event->agreed_value;
                $status = UnitStatus::InStock;
                $notBefore = $latest = $event->date;

                continue;
            }

            if ($status === UnitStatus::Sold) {
                throw ValidationException::withMessages(['item' => $isSale ? __('cng.sold_again', ['contract' => $event->contract_no]) : __('cng.cost_only_in_stock')]);
            }

            if ($isSale) {
                $this->setSaleCost($event, $cost);
                $status = UnitStatus::Sold;
                $notBefore = $event->date;
            } else {
                $cost = Money::add($cost, $event->amount);
            }

            $latest = $latest === null || $event->date->greaterThan($latest) ? $event->date : $latest;
        }

        $unit->update(['total_cost' => $cost, 'status' => $status]);
    }

    /**
     * @return Collection<int, CngUnitCost|Contract|ContractReturn>
     */
    private function events(CngUnit $unit): Collection
    {
        return collect([
            ...$unit->costs()->standing()->get(),
            ...$unit->contracts()->standing()->get(),
            ...ContractReturn::query()->standing()->whereIn('contract_id', $unit->contracts()->standing()->select('id'))->get(),
        ])->sortBy([['date', 'asc'], ['sequence', 'asc']])->values();
    }

    private function refuseWrongDay(CarbonImmutable $date, ?CarbonImmutable $notBefore): void
    {
        if ($notBefore !== null && $date->lessThan($notBefore)) {
            throw ValidationException::withMessages(['date' => __('cng.wrong_day_order', ['date' => $notBefore->format('d/m/Y')])]);
        }
    }

    private function setSaleCost(Contract $contract, string $cost): void
    {
        if (Money::compare($contract->unit_cost, $cost) !== 0) {
            $contract->update(['unit_cost' => $cost]);
            $this->ledger->sync($contract->load(Contract::entryRelations()));
        }
    }
}
