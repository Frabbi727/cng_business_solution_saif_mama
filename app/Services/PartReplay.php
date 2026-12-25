<?php

namespace App\Services;

use App\Enums\PartAdjustmentReason;
use App\Ledger\Document;
use App\Models\Part;
use App\Models\PartAdjustment;
use App\Models\PartReturn;
use App\Models\PartReturnItem;
use App\Models\PartSaleItem;
use App\Models\PurchaseItem;
use App\Models\SupplierReturnItem;
use App\Support\Money;
use App\Support\Quantity;
use Carbon\CarbonImmutable;
use Generator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Goes through everything that happened to a product by day, and within a day in its original order, and saves what follows from it:
 * how much is in stock, what that is worth, and the cost of each sale, return, count and damage.
 */
class PartReplay
{
    /** How many movements or documents are in memory at a time. */
    private const CHUNK = 500;

    public function __construct(private LedgerService $ledger) {}

    /**
     * Documents whose cost changed are posted again, each once. When a new document comes after everything else of a product,
     * only that document is worked out, from the stock as it is.
     *
     * @param  iterable<int>  $partIds
     * @param  (Model&Document)|null  $document  the document just written, new or corrected
     *
     * @throws ValidationException when there would be less than nothing in stock on some day, or more would come back than was sold
     */
    public function run(iterable $partIds, (Model&Document)|null $document = null): void
    {
        $changed = [];

        foreach (Part::query()->with('brand')->findMany(collect($partIds)->unique()) as $part) {
            foreach ($this->replay($part, $this->comesLast($part, $document) ? $document : null) as [$class, $id]) {
                $changed[$class][$id] = $id;
            }
        }

        foreach ($changed as $class => $ids) {
            foreach (array_chunk($ids, self::CHUNK) as $some) {
                foreach ($class::query()->with($class::entryRelations())->findMany($some) as $source) {
                    $this->ledger->sync($source);
                }
            }
        }
    }

    /**
     * How much there was at the end of a day, and what it was worth.
     *
     * @return array{string, string} quantity and value
     */
    public function stockOn(Part $part, ?CarbonImmutable $day): array
    {
        if ($day === null || ! $day->isBefore(CarbonImmutable::today())) {
            return [$part->qty_on_hand, $part->stock_value];
        }

        $sums = DB::query()->fromSub($this->movements($part), 'movements')->where('date', '<=', $day->toDateString())
            ->selectRaw('coalesce(sum(qty), 0)::numeric(12, 3)::text as qty, coalesce(sum(value), 0)::numeric(14, 2)::text as value')->first();

        return [$sums->qty, $sums->value];
    }

    /**
     * @param  (Model&Document)|null  $only  work out only this document, on top of the stock as it is
     * @return list<array{class-string<Model&Document>, int}> the documents whose cost changed
     */
    private function replay(Part $part, (Model&Document)|null $only): array
    {
        [$qty, $value] = $only === null ? ['0.000', '0.00'] : [$part->qty_on_hand, $part->stock_value];
        // The last stock that was not empty, for the average cost when nothing is left.
        [$knownQty, $knownValue] = [$qty, $value];
        $changed = [];

        foreach ($this->events($part, $only) as $event) {
            $document = $event->document();
            $average = fn (string $some): string => Quantity::isZero($knownQty) ? '0.00' : Money::share($knownValue, $some, $knownQty);

            if ($event instanceof PurchaseItem) {
                [$qtyChange, $valueChange, $worked] = [$event->qty, Money::add($event->line_total, $event->extra_share), []];
            } elseif ($event instanceof PartSaleItem) {
                $this->refuseShort($part, $event->qty, $qty, $document);
                $cost = self::cost($event->qty, $qty, $value);
                [$qtyChange, $valueChange, $worked] = [bcsub('0', $event->qty, 3), Money::negate($cost), ['cost_total' => $cost]];
            } elseif ($event instanceof PartReturnItem) {
                $worked = $document->part_sale_id === null ? ['cost' => $average($event->qty), 'discount' => '0.00'] : $this->returned($part, $event, $document);
                [$qtyChange, $valueChange] = $event->back_to_stock ? [$event->qty, $worked['cost']] : ['0.000', '0.00'];
            } elseif ($event instanceof SupplierReturnItem) {
                $this->refuseShort($part, $event->qty, $qty, $document);
                $cost = self::cost($event->qty, $qty, $value);
                [$qtyChange, $valueChange, $worked] = [bcsub('0', $event->qty, 3), Money::negate($cost), ['cost' => $cost]];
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
                $changed[] = [$document::class, $document->id];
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
    private function returned(Part $part, PartReturnItem $item, PartReturn $return): array
    {
        $words = ['part' => $part->fullName(), 'date' => $return->date->format('d/m/Y')];
        $earlier = fn (Builder $query) => $query->standing()->whereRaw('(date, sequence) < (?, ?)', [$return->date->toDateString(), $return->sequence]);
        $line = PartSaleItem::query()->where('part_id', $part->id)->where('part_sale_id', $return->part_sale_id)->whereHas('sale', $earlier)->first();
        $before = bcadd((string) PartReturnItem::query()->where('part_id', $part->id)
            ->whereHas('return', fn (Builder $query) => $earlier($query)->where('part_sale_id', $return->part_sale_id))->sum('qty'), '0', 3);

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
     * Whether a document is new and nothing of the product comes after it, so the stock as it is can be used.
     */
    private function comesLast(Part $part, (Model&Document)|null $document): bool
    {
        if ($document === null || ! $document->wasRecentlyCreated) {
            return false;
        }

        // The average of an empty stock is only known from what came before.
        $needsAverage = $document instanceof PartReturn || $document instanceof PartAdjustment;

        return ! ($needsAverage && Quantity::isZero($part->qty_on_hand))
            && ! $this->hasEntriesAfter($part, $document->date);
    }

    /**
     * Whether anything happened to the product on a later day, so its cost will be worked out again from this day.
     */
    public function hasEntriesAfter(Part $part, CarbonImmutable $day): bool
    {
        return DB::query()->fromSub($this->movements($part), 'movements')->where('date', '>', $day->toDateString())->exists();
    }

    /**
     * What happened to a product, in order.
     *
     * @return Generator<int, PurchaseItem|PartSaleItem|PartReturnItem|SupplierReturnItem|PartAdjustment>
     */
    private function events(Part $part, (Model&Document)|null $only): Generator
    {
        $rows = DB::query()->fromSub($this->movements($part), 'movements')
            ->when($only !== null, fn ($query) => $query->where('document', $only->getMorphClass())->where('document_id', $only->getKey()))
            ->orderBy('date')->orderBy('sequence')->orderBy('id')->get(['document', 'id']);

        foreach ($rows->chunk(self::CHUNK) as $some) {
            $events = $some->groupBy('document')->map(fn (Collection $rows, string $document) => (match ($document) {
                'purchase' => PurchaseItem::query()->with('purchase'),
                'part_sale' => PartSaleItem::query()->with('sale'),
                'part_return' => PartReturnItem::query()->with('return'),
                'supplier_return' => SupplierReturnItem::query()->with('return'),
                'part_adjustment' => PartAdjustment::query(),
            })->findMany($rows->pluck('id'))->keyBy('id'));

            foreach ($some as $row) {
                yield $events[$row->document][$row->id];
            }
        }
    }

    /**
     * Every movement of a product as plain rows, with what it changed in quantity and value.
     */
    private function movements(Part $part): QueryBuilder
    {
        $of = fn (string $document, string $table, string $items, string $key, string $qty, string $value): QueryBuilder => DB::table($items)
            ->join($table, "{$table}.id", '=', "{$items}.{$key}")->where("{$items}.part_id", $part->id)->whereNull("{$table}.cancelled_at")
            ->selectRaw("'{$document}' as document, {$items}.id, {$table}.id as document_id, {$table}.date, {$table}.sequence, {$qty} as qty, {$value} as value");

        return $of('purchase', 'purchases', 'purchase_items', 'purchase_id', 'qty', 'line_total + extra_share')
            ->unionAll($of('part_sale', 'part_sales', 'part_sale_items', 'part_sale_id', '-qty', '-cost_total'))
            ->unionAll($of('part_return', 'part_returns', 'part_return_items', 'part_return_id', 'case when back_to_stock then qty else 0 end', 'case when back_to_stock then cost else 0 end'))
            ->unionAll($of('supplier_return', 'supplier_returns', 'supplier_return_items', 'supplier_return_id', '-qty', '-cost'))
            ->unionAll(DB::table('part_adjustments')->where('part_id', $part->id)->whereNull('cancelled_at')
                ->selectRaw("'part_adjustment' as document, id, id as document_id, date, sequence, qty_change as qty, value_change as value"));
    }
}
