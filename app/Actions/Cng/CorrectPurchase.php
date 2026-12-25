<?php

namespace App\Actions\Cng;

use App\Actions\DocumentCorrection;
use App\Enums\Division;
use App\Enums\UnitStatus;
use App\Ledger\Document;
use App\Models\CngUnit;
use App\Models\CngUnitCost;
use App\Models\Purchase;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\ValidationException;

class CorrectPurchase extends DocumentCorrection
{
    protected function find(int $id): Purchase
    {
        return Purchase::query()->where('division', Division::Cng)->findOrFail($id);
    }

    /**
     * @param  Purchase  $document
     */
    protected function validate(Model&Document $document, array $data): array
    {
        $clean = app(BuyCng::class)->validate($data, $document);
        $this->refuseToLose($document, array_filter(array_column($clean['units'], 'id')));
        $firstCost = CngUnitCost::query()->standing()->whereIn('cng_unit_id', $document->units()->select('id'))->min('date');

        if ($firstCost !== null && $clean['date']->toDateString() > $firstCost) {
            throw ValidationException::withMessages(['date' => __('cng.bought_after_cost')]);
        }

        return $clean;
    }

    /**
     * @param  Purchase  $document
     */
    protected function change(Model&Document $document, array $clean): void
    {
        app(BuyCng::class)->write($document, $clean);
    }

    /**
     * @param  Purchase  $document
     */
    protected function delete(Model&Document $document, string $reason): void
    {
        $this->refuseToLose($document, []);
        $document->save();
        $document->units()->update(['status' => UnitStatus::Cancelled]);
        $this->ledger->sync($document);
    }

    /**
     * A CNG that is sold, or that money was spent on, cannot disappear from its purchase.
     *
     * @param  list<int>  $kept
     *
     * @throws ValidationException
     */
    private function refuseToLose(Purchase $purchase, array $kept): void
    {
        $lost = $purchase->units()->whereKeyNot($kept)->where('status', '<>', UnitStatus::Cancelled)->orderBy('id')->get();
        $sold = $lost->first(fn (CngUnit $unit): bool => $unit->status === UnitStatus::Sold);

        if ($sold !== null) {
            throw ValidationException::withMessages(['item' => __('cng.unit_is_sold', ['chassis' => $sold->chassis_no])]);
        }

        $returned = $lost->first(fn (CngUnit $unit): bool => $unit->contracts()->standing()->exists());

        if ($returned !== null) {
            throw ValidationException::withMessages(['item' => __('cng.unit_was_sold', ['chassis' => $returned->chassis_no])]);
        }

        $withCost = $lost->first(fn (CngUnit $unit): bool => $unit->costs()->standing()->exists());

        if ($withCost !== null) {
            throw ValidationException::withMessages(['item' => __('cng.unit_has_costs', ['chassis' => $withCost->chassis_no])]);
        }
    }
}
