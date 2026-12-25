<?php

namespace App\Services;

use App\Models\Part;
use App\Models\Purchase;
use App\Models\PurchaseItem;
use App\Support\Money;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * Goes through everything that happened to a product by day, and within a day in its original order, and saves what follows from it:
 * how much is in stock and what that is worth.
 */
class PartReplay
{
    /**
     * @param  iterable<int>  $partIds
     */
    public function run(iterable $partIds): void
    {
        foreach (Part::query()->findMany(collect($partIds)->unique()) as $part) {
            $this->replay($part);
        }
    }

    private function replay(Part $part): void
    {
        $qty = '0.000';
        $value = '0.00';

        foreach ($this->events($part) as $item) {
            $qty = bcadd($qty, $item->qty, 3);
            $value = Money::sum([$value, $item->line_total, $item->extra_share]);
        }

        $part->update(['qty_on_hand' => $qty, 'stock_value' => $value]);
    }

    /**
     * @return Collection<int, PurchaseItem>
     */
    private function events(Part $part): Collection
    {
        return PurchaseItem::query()->where('part_id', $part->id)->with('purchase')
            ->whereHas('purchase', fn (Builder $purchase) => $purchase->standing())->get()
            ->sortBy([fn (PurchaseItem $a, PurchaseItem $b): int => $this->place($a->purchase) <=> $this->place($b->purchase)])->values()->toBase();
    }

    /**
     * @return array{string, int}
     */
    private function place(Purchase $document): array
    {
        return [$document->date->toDateString(), $document->sequence];
    }
}
