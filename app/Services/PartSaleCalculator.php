<?php

namespace App\Services;

use App\Models\PartSale;
use App\Support\Money;
use Illuminate\Support\Facades\DB;

/**
 * The only place that works out what is still owed on a parts bill.
 */
class PartSaleCalculator
{
    public function due(PartSale $sale): string
    {
        return $this->sums([$sale->id])[$sale->id]['due'];
    }

    /**
     * What is owed and what was received, of many bills in one query. A deleted bill owes nothing.
     *
     * @param  list<int>|null  $ids  null for every bill
     * @return array<int, array{due: string, paid: string}> by sale id
     */
    public function sums(?array $ids): array
    {
        return DB::table('part_sales')->when($ids !== null, fn ($query) => $query->whereIn('id', $ids))
            ->selectRaw('id, cancelled_at is null as counts, total - paid_now as due, paid_now as paid')
            ->get()->mapWithKeys(fn (object $row): array => [$row->id => [
                'due' => $row->counts ? Money::add($row->due, '0') : '0.00',
                'paid' => Money::add($row->paid, '0'),
            ]])->all();
    }

    /**
     * Bills with something still to collect.
     *
     * @return list<int>
     */
    public function openIds(): array
    {
        return array_keys(array_filter($this->sums(null), fn (array $sums): bool => ! Money::isZero($sums['due'])));
    }
}
