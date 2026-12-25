<?php

namespace App\Services;

use App\Enums\ContractStatus;
use App\Models\Contract;
use App\Models\PartSale;
use App\Support\Money;

/**
 * What customers bought and paid in all, over their Mobil bills and CNG contracts.
 */
class CustomerCalculator
{
    public function __construct(private PartSaleCalculator $sales, private ContractCalculator $contracts) {}

    /**
     * The bill is what is left to pay for after waivers and returns, so bill less paid is what the customer owes.
     * Deleted bills and returned CNGs do not count. Money held as an advance is not paid until a bill uses it.
     *
     * @param  list<int>  $ids
     * @return array<int, array{bill: string, paid: string}> by customer id
     */
    public function totals(array $ids): array
    {
        $totals = array_fill_keys($ids, ['bill' => '0.00', 'paid' => '0.00']);
        $add = function (int $customerId, string $bill, string $paid) use (&$totals): void {
            $totals[$customerId] = ['bill' => Money::add($totals[$customerId]['bill'], $bill), 'paid' => Money::add($totals[$customerId]['paid'], $paid)];
        };

        $sales = PartSale::query()->standing()->whereIn('customer_id', $ids)->get(['id', 'customer_id', 'total']);
        $sums = $this->sales->sums($sales->modelKeys());

        foreach ($sales as $sale) {
            ['paid' => $paid, 'refunded' => $refunded, 'waived' => $waived, 'returned' => $returned] = $sums[$sale->id];
            $add($sale->customer_id, Money::sub($sale->total, Money::add($waived, $returned)), Money::sub($paid, $refunded));
        }

        $contracts = Contract::query()->whereIn('status', [ContractStatus::Active, ContractStatus::Closed])->whereIn('customer_id', $ids)
            ->get(['id', 'customer_id', 'down_payment', 'principal', 'interest_total']);
        $sums = $this->contracts->sums($contracts->modelKeys());

        foreach ($contracts as $contract) {
            ['paid' => $paid, 'waived' => $waived, 'charged' => $charged] = $sums[$contract->id];
            $agreed = Money::sum([$contract->down_payment, $contract->principal, $contract->interest_total, $charged]);
            $add($contract->customer_id, Money::sub($agreed, $waived), Money::add($contract->down_payment, $paid));
        }

        return $totals;
    }
}
