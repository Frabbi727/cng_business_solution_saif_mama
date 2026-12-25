<?php

namespace App\Services;

use App\Enums\PartAdjustmentReason;
use App\Ledger\Document;
use App\Models\Part;
use App\Models\PartAdjustment;
use App\Models\PartReturnItem;
use App\Models\PartSaleItem;
use App\Models\PurchaseItem;
use App\Support\Money;
use App\Support\Quantity;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

/**
 * Goes through everything that happened to a product by day, and within a day in its original order, and saves what follows from it:
 * how much is in stock, what that is worth, and the cost of each sale, return, count and damage.
 */
class PartReplay
{
    public function __construct(private LedgerService $ledger) {}

    /**
     * Documents whose cost changed are posted again, each once.
     *
     * @param  iterable<int>  $partIds
     *
     * @throws ValidationException when there would be less than nothing in stock on some day, or more would come back than was sold
     */
    public function run(iterable $partIds): void
    {
        $changed = [];

        foreach (Part::query()->with('brand')->findMany(collect($partIds)->unique()) as $part) {
            foreach ($this->replay($part) as $document) {
                $changed[$document->getMorphClass()][$document->getKey()] = $document::class;
            }
        }

        foreach ($changed as $documents) {
            $class = reset($documents);

            foreach ($class::query()->with($class::entryRelations())->findMany(array_keys($documents)) as $document) {
                $this->ledger->sync($document);
            }
        }
    }

    /**
     * @return list<Model&Document> the documents whose cost changed
     */
    private function replay(Part $part): array
    {
        $qty = '0.000';
        $value = '0.00';
        // The last stock that was not empty, for the average cost when nothing is left.
        [$knownQty, $knownValue] = [$qty, $value];
        $sold = $returned = $changed = [];

        foreach ($this->events($part) as $event) {
            $document = $event->document();
            $average = fn (string $some): string => Quantity::isZero($knownQty) ? '0.00' : Money::share($knownValue, $some, $knownQty);

            if ($event instanceof PurchaseItem) {
                [$qtyChange, $valueChange, $worked] = [$event->qty, Money::add($event->line_total, $event->extra_share), []];
            } elseif ($event instanceof PartSaleItem) {
                $this->refuseShort($part, $event->qty, $qty, $document);
                $cost = self::cost($event->qty, $qty, $value);
                [$qtyChange, $valueChange, $worked] = [bcsub('0', $event->qty, 3), Money::negate($cost), ['cost_total' => $cost]];
                $sold[$document->id] = $event;
            } elseif ($event instanceof PartReturnItem) {
                $saleId = $document->part_sale_id;
                $worked = $saleId === null ? ['cost' => $average($event->qty), 'discount' => '0.00']
                    : $this->returned($part, $event, $sold[$saleId] ?? null, $returned[$saleId] ?? '0.000');
                $returned[$saleId] = bcadd($returned[$saleId] ?? '0', $event->qty, 3);
                [$qtyChange, $valueChange] = $event->back_to_stock ? [$event->qty, $worked['cost']] : ['0.000', '0.00'];
            } else {
                $qtyChange = $event->reason === PartAdjustmentReason::Count ? bcsub($event->counted_qty, $qty, 3) : $event->qty_change;
                $taken = bcsub('0', $qtyChange, 3);

                if (bccomp($taken, '0', 3) > 0) {
                    $this->refuseShort($part, $taken, $qty, $document);
                    $valueChange = Money::negate(self::cost($taken, $qty, $value));
                } else {
                    $valueChange = $average($qtyChange);
                }

                $worked = ['qty_change' => $qtyChange, 'value_change' => $valueChange];
            }

            if ($event->fill($worked)->isDirty()) {
                $event->save();
                $changed[] = $document;
            }

            $qty = bcadd($qty, $qtyChange, 3);
            $value = Money::add($value, $valueChange);

            if (! Quantity::isZero($qty)) {
                [$knownQty, $knownValue] = [$qty, $value];
            }
        }

        $part->update(['qty_on_hand' => $qty, 'stock_value' => $value]);

        return $changed;
    }

    /**
     * What a quantity costs at the current average. Taking the last of it takes all the value.
     */
    public static function cost(string $qty, string $inStock, string $stockValue): string
    {
        return bccomp($qty, $inStock, 3) >= 0 ? $stockValue : Money::share($stockValue, $qty, $inStock);
    }

    /**
     * The part of an amount of a sale line that belongs to the next quantity returned, so that all returns together give back exactly the whole.
     */
    public static function portion(string $amount, string $before, string $qty, string $soldQty): string
    {
        return Money::sub(Money::share($amount, bcadd($before, $qty, 3), $soldQty), Money::share($amount, $before, $soldQty));
    }

    /**
     * @return array{cost: string, discount: string}
     */
    private function returned(Part $part, PartReturnItem $item, ?PartSaleItem $line, string $before): array
    {
        $words = ['part' => $part->fullName(), 'date' => $item->document()->date->format('d/m/Y')];

        if ($line === null) {
            throw ValidationException::withMessages(['item' => __('parts.return_without_sale', $words)]);
        }

        if (bccomp(bcadd($before, $item->qty, 3), $line->qty, 3) > 0) {
            throw ValidationException::withMessages(['item' => __('parts.returned_too_much', [...$words, 'sold' => Quantity::format($line->qty)])]);
        }

        return [
            'cost' => self::portion($line->cost_total, $before, $item->qty, $line->qty),
            'discount' => self::portion(Money::add($line->discount_amount, $line->bill_discount_share), $before, $item->qty, $line->qty),
        ];
    }

    private function refuseShort(Part $part, string $needed, string $inStock, Document $document): void
    {
        if (bccomp($needed, $inStock, 3) > 0) {
            throw ValidationException::withMessages(['item' => __('parts.short_on', [
                'part' => $part->fullName(), 'left' => Quantity::format($inStock), 'document' => $document->entryTitle(), 'date' => $document->date->format('d/m/Y'),
            ])]);
        }
    }

    /**
     * @return Collection<int, PurchaseItem|PartSaleItem|PartReturnItem|PartAdjustment>
     */
    private function events(Part $part): Collection
    {
        $itemsOf = fn (string $model, string $document) => $model::query()->where('part_id', $part->id)->with($document)
            ->whereHas($document, fn (Builder $query) => $query->standing())->get();

        return collect([
            ...$itemsOf(PurchaseItem::class, 'purchase'),
            ...$itemsOf(PartSaleItem::class, 'sale'),
            ...$itemsOf(PartReturnItem::class, 'return'),
            ...PartAdjustment::query()->standing()->where('part_id', $part->id)->get(),
        ])->sort(fn (Model $a, Model $b): int => $this->place($a) <=> $this->place($b))->values();
    }

    /**
     * @return array{string, int}
     */
    private function place(PurchaseItem|PartSaleItem|PartReturnItem|PartAdjustment $event): array
    {
        return [$event->document()->date->toDateString(), $event->document()->sequence];
    }
}
