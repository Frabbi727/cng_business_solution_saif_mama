<?php

namespace App\Services;

use App\Enums\UnitCostType;
use App\Models\CngUnit;
use App\Models\CngUnitCost;
use App\Models\ContractReturn;
use App\Support\Money;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;

/**
 * What the cost of a CNG is made of, for the owner to read. UnitReplay works out the total, and these lines add up to it.
 *
 * @phpstan-type Line array{label: string, date: ?CarbonImmutable, amount: string, deleted: bool, url: ?string}
 * @phpstan-type Group array{label: string, total: string, detail: ?string, lines: list<Line>}
 */
class UnitCostBreakdown
{
    /**
     * A CNG that was taken back starts again from the agreed value, so what came before that is only history.
     *
     * @return array{groups: list<Group>, before: list<Group>}
     */
    public function of(CngUnit $unit): array
    {
        $costs = $unit->costs()->orderBy('date')->orderBy('sequence')->get();
        $return = ContractReturn::query()->standing()->whereIn('contract_id', $unit->contracts()->standing()->select('id'))
            ->orderByDesc('date')->orderByDesc('sequence')->first();

        if ($return === null) {
            return ['groups' => $this->sinceBuying($unit, $costs), 'before' => []];
        }

        [$after, $before] = $costs->partition(fn (CngUnitCost $cost): bool => [$cost->date->toDateString(), $cost->sequence] > [$return->date->toDateString(), $return->sequence]);
        $start = $this->group(__('cng.taken_back_for'), [$this->line(__('cng.taken_back_for'), $return->agreed_value, $return->date, $return->correctionUrl())]);

        return ['groups' => [$start, ...$this->byType($after)], 'before' => $this->sinceBuying($unit, $before)];
    }

    /**
     * @param  Collection<int, CngUnitCost>  $costs
     * @return list<Group>
     */
    private function sinceBuying(CngUnit $unit, Collection $costs): array
    {
        $purchase = $unit->purchase;
        $price = $this->line(__('cng.price'), $unit->purchase_price, $purchase?->date, $purchase?->correctionUrl());

        return [
            $this->group(__('cng.price'), [$price], $purchase?->supplier->name),
            ...$this->byType($costs, [UnitCostType::Carrying->value => $unit->carrying_cost, UnitCostType::Decoration->value => $unit->decoration_cost], $purchase?->date),
        ];
    }

    /**
     * @param  Collection<int, CngUnitCost>  $costs
     * @param  array<string, string>  $whileBuying  amounts by type
     * @return list<Group>
     */
    private function byType(Collection $costs, array $whileBuying = [], ?CarbonImmutable $boughtOn = null): array
    {
        $groups = [];

        foreach ([UnitCostType::Carrying, UnitCostType::Decoration, UnitCostType::Other] as $type) {
            $bought = $whileBuying[$type->value] ?? '0.00';
            $lines = [
                ...(Money::isZero($bought) ? [] : [$this->line(__('cng.while_buying'), $bought, $boughtOn)]),
                ...$costs->where('type', $type)->map(fn (CngUnitCost $cost): array => $this->line($cost->name ?? $type->label(), $cost->amount, $cost->date, $cost->correctionUrl(), $cost->isCancelled()))->values()->all(),
            ];

            if ($lines !== []) {
                $groups[] = $this->group($type->label(), $lines);
            }
        }

        return $groups;
    }

    /**
     * @param  list<Line>  $lines
     * @return Group
     */
    private function group(string $label, array $lines, ?string $detail = null): array
    {
        $counted = array_filter($lines, fn (array $line): bool => ! $line['deleted']);

        return ['label' => $label, 'total' => Money::sum(array_column($counted, 'amount')), 'detail' => $detail, 'lines' => $lines];
    }

    /**
     * @return Line
     */
    private function line(string $label, string $amount, ?CarbonImmutable $date, ?string $url = null, bool $isDeleted = false): array
    {
        return ['label' => $label, 'date' => $date, 'amount' => $amount, 'deleted' => $isDeleted, 'url' => $url];
    }
}
