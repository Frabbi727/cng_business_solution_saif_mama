<?php

namespace App\Services;

use App\Models\Part;
use App\Models\Purchase;
use App\Models\PurchaseItem;
use App\Support\Money;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;

/**
 * What buying a product would do to its stock and cost, before anything is saved. For the owner only.
 */
class PurchasePreview
{
    /** From this many percent away from the last buying price, the owner is asked to look again. */
    private const UNUSUAL_PERCENT = '20';

    public function __construct(private PartReplay $replay) {}

    /**
     * The last purchases of a product that are not deleted, newest first.
     *
     * @return Collection<int, PurchaseItem>
     */
    public function earlier(Part $part, int $most = 5): Collection
    {
        $of = fn (string $column) => Purchase::query()->select($column)->whereColumn('purchases.id', 'purchase_items.purchase_id');

        return PurchaseItem::query()->where('part_id', $part->id)->whereHas('purchase', fn (Builder $query) => $query->standing())
            ->with('purchase.supplier')->orderByDesc($of('date'))->orderByDesc($of('sequence'))->limit($most)->get();
    }

    /**
     * Stock, value and average cost after the purchase. Null when a value is missing, or when later entries would change the cost again.
     *
     * @return array{qty: string, value: string, average: string}|null
     */
    public function after(Part $part, ?CarbonImmutable $day, ?string $qty, ?string $total, ?string $extra): ?array
    {
        if ($day === null || $qty === null || $total === null || $extra === null || $this->replay->hasEntriesAfter($part, $day)) {
            return null;
        }

        $newQty = bcadd($part->qty_on_hand, $qty, 3);
        $newValue = Money::sum([$part->stock_value, $total, $extra]);

        return ['qty' => $newQty, 'value' => $newValue, 'average' => Money::share($newValue, '1', $newQty)];
    }

    /**
     * @param  string|null  $average  the average cost after the purchase, when it is known
     * @param  PurchaseItem|null  $last  the last time it was bought
     * @return list<string>
     */
    public function warnings(string $salePrice, ?string $average, string $qty, string $total, string $extra, ?PurchaseItem $last): array
    {
        $costNow = Money::share(Money::add($total, $extra), '1', $qty);
        $lastEach = $last === null ? null : self::each($last->line_total, $last->qty);

        return array_values(array_filter([
            match (true) {
                $average !== null && Money::compare($salePrice, $average) < 0 => __('parts.warn_loss', ['cost' => Money::format($average)]),
                Money::compare($salePrice, $costNow) < 0 => __('parts.warn_restock', ['cost' => Money::format($costNow)]),
                default => null,
            },
            $lastEach !== null && $this->isUnusual(self::each($total, $qty), $lastEach) ? __('parts.warn_unusual', ['last' => Money::format($lastEach)]) : null,
        ]));
    }

    /**
     * What the supplier takes for one, without transport.
     */
    public static function each(string $total, string $qty): string
    {
        return Money::share($total, '1', $qty);
    }

    private function isUnusual(string $each, string $lastEach): bool
    {
        $difference = ltrim(Money::sub($each, $lastEach), '-');

        return bccomp(bcmul($difference, '100', 2), bcmul($lastEach, self::UNUSUAL_PERCENT, 2), 2) >= 0;
    }
}
