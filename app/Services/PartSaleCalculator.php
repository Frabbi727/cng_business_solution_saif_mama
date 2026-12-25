<?php

namespace App\Services;

use App\Models\PartSale;
use App\Support\Money;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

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
     * What is owed, received and forgiven, of many bills in one query. A deleted bill owes nothing.
     *
     * @param  list<int>|null  $ids  null for every bill
     * @return array<int, array{due: string, paid: string, waived: string}> by sale id
     */
    public function sums(?array $ids): array
    {
        $added = fn (string $table) => DB::table($table)->whereNull('cancelled_at')->whereNotNull('part_sale_id')
            ->when($ids !== null, fn ($query) => $query->whereIn('part_sale_id', $ids))->groupBy('part_sale_id')->selectRaw('part_sale_id, sum(amount) as amount');

        return DB::table('part_sales')->when($ids !== null, fn ($query) => $query->whereIn('part_sales.id', $ids))
            ->leftJoinSub($added('customer_payments'), 'payments', 'payments.part_sale_id', '=', 'part_sales.id')
            ->leftJoinSub($added('part_sale_waivers'), 'waivers', 'waivers.part_sale_id', '=', 'part_sales.id')
            ->selectRaw('part_sales.id, cancelled_at is null as counts, total, paid_now + coalesce(payments.amount, 0) as paid, coalesce(waivers.amount, 0) as waived')
            ->get()->mapWithKeys(fn (object $row): array => [$row->id => [
                'due' => $row->counts ? Money::sub(Money::sub($row->total, $row->paid), $row->waived) : '0.00',
                'paid' => Money::add($row->paid, '0'),
                'waived' => Money::add($row->waived, '0'),
            ]])->all();
    }

    /**
     * @throws ValidationException when more was received and forgiven than the bill is
     */
    public function refuseOverpaid(PartSale $sale): void
    {
        $due = $this->due($sale);

        if (Money::compare($due, '0') < 0) {
            throw ValidationException::withMessages(['item' => __('parts.overpaid', ['sale' => $sale->sale_no, 'amount' => Money::format(Money::negate($due))])]);
        }
    }

    /**
     * The bills of a customer with something still to collect, oldest first.
     *
     * @return Collection<int, PartSale>
     */
    public function openOf(int $customerId): Collection
    {
        $sales = PartSale::query()->standing()->where('customer_id', $customerId)->orderBy('sequence')->get();
        $sums = $this->sums($sales->modelKeys());

        return $sales->reject(fn (PartSale $sale): bool => Money::isZero($sums[$sale->id]['due']))->values();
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
