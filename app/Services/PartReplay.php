<?php

namespace App\Services;

use App\Models\Part;
use App\Models\PartSale;
use App\Models\PartSaleItem;
use App\Models\PurchaseItem;
use App\Support\Money;
use App\Support\Quantity;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

/**
 * Goes through everything that happened to a product by day, and within a day in its original order, and saves what follows from it:
 * how much is in stock, what that is worth, and the cost of each sale.
 */
class PartReplay
{
    public function __construct(private LedgerService $ledger) {}

    /**
     * Documents whose cost changed are posted again, each once.
     *
     * @param  iterable<int>  $partIds
     *
     * @throws ValidationException when there would be less than nothing in stock on some day
     */
    public function run(iterable $partIds): void
    {
        $changedSales = [];

        foreach (Part::query()->findMany(collect($partIds)->unique()) as $part) {
            $changedSales = [...$changedSales, ...$this->replay($part)];
        }

        foreach (PartSale::query()->with(PartSale::entryRelations())->findMany(array_unique($changedSales)) as $sale) {
            $this->ledger->sync($sale);
        }
    }

    /**
     * @return list<int> ids of the sales whose cost changed
     */
    private function replay(Part $part): array
    {
        $qty = '0.000';
        $value = '0.00';
        $changedSales = [];

        foreach ($this->events($part) as $item) {
            if ($item instanceof PurchaseItem) {
                $qty = bcadd($qty, $item->qty, 3);
                $value = Money::sum([$value, $item->line_total, $item->extra_share]);

                continue;
            }

            if (bccomp($item->qty, $qty, 3) > 0) {
                throw ValidationException::withMessages(['item' => __('parts.short_on', [
                    'part' => $part->fullName(), 'left' => Quantity::format($qty), 'document' => $item->document()->entryTitle(), 'date' => $item->document()->date->format('d/m/Y'),
                ])]);
            }

            $cost = self::cost($item->qty, $qty, $value);

            if (Money::compare($item->cost_total, $cost) !== 0) {
                $item->update(['cost_total' => $cost]);
                $changedSales[] = $item->part_sale_id;
            }

            $qty = bcsub($qty, $item->qty, 3);
            $value = Money::sub($value, $cost);
        }

        $part->update(['qty_on_hand' => $qty, 'stock_value' => $value]);

        return $changedSales;
    }

    /**
     * What a quantity costs at the current average. Taking the last of it takes all the value.
     */
    public static function cost(string $qty, string $inStock, string $stockValue): string
    {
        return bccomp($qty, $inStock, 3) >= 0 ? $stockValue : Money::share($stockValue, $qty, $inStock);
    }

    /**
     * @return Collection<int, PurchaseItem|PartSaleItem>
     */
    private function events(Part $part): Collection
    {
        $standing = fn (Builder $document) => $document->standing();

        return collect([
            ...PurchaseItem::query()->where('part_id', $part->id)->with('purchase')->whereHas('purchase', $standing)->get(),
            ...PartSaleItem::query()->where('part_id', $part->id)->with('sale')->whereHas('sale', $standing)->get(),
        ])->sortBy([fn (PurchaseItem|PartSaleItem $a, PurchaseItem|PartSaleItem $b): int => $this->place($a) <=> $this->place($b)])->values();
    }

    /**
     * @return array{string, int}
     */
    private function place(PurchaseItem|PartSaleItem $item): array
    {
        return [$item->document()->date->toDateString(), $item->document()->sequence];
    }
}
