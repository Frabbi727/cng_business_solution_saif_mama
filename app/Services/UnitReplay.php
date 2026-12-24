<?php

namespace App\Services;

use App\Enums\UnitStatus;
use App\Models\CngUnit;
use App\Support\Money;

/**
 * Works out what a CNG cost and whether it is in stock, from everything that happened to it.
 */
class UnitReplay
{
    public function run(CngUnit $unit): void
    {
        if ($unit->status === UnitStatus::Cancelled) {
            return;
        }

        $unit->update([
            'total_cost' => Money::sum([$unit->purchase_price, $unit->extra_share, ...$unit->costs()->standing()->pluck('amount')]),
            'status' => UnitStatus::InStock,
        ]);
    }
}
