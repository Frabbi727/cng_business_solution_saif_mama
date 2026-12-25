<?php

namespace App\Services;

use App\Models\ActivityLog;
use App\Models\Part;
use App\Models\PartSale;
use App\Models\PartSaleItem;
use App\Models\Purchase;
use App\Models\PurchaseItem;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;

/**
 * What happened to a product before: its selling prices, purchases and sales. Newest first.
 */
class ProductHistory
{
    /**
     * Every selling price it was given. The first one has no old value.
     *
     * @return Builder<ActivityLog>
     */
    public function prices(Part $part): Builder
    {
        return ActivityLog::query()->whereMorphedTo('subject', $part)->whereNotNull('new_values->sale_price')->orderByDesc('created_at')->orderByDesc('id');
    }

    /**
     * The selling prices it had before the present one, with the day each ended.
     *
     * @return Collection<int, ActivityLog>
     */
    public function earlierPrices(Part $part, int $most = 3): Collection
    {
        return $this->prices($part)->whereNotNull('old_values->sale_price')->limit($most)->get();
    }

    /**
     * The selling price just before the first change after a moment. Null when it has not changed since.
     */
    public function priceBefore(Part $part, CarbonInterface $moment): ?string
    {
        return $this->prices($part)->whereNotNull('old_values->sale_price')->where('created_at', '>', $moment)
            ->reorder('created_at')->orderBy('id')->first()?->old_values['sale_price'];
    }

    /**
     * Purchases that are not deleted. For the owner only.
     *
     * @return Builder<PurchaseItem>
     */
    public function purchases(Part $part): Builder
    {
        $of = fn (string $column) => Purchase::query()->select($column)->whereColumn('purchases.id', 'purchase_items.purchase_id');

        return PurchaseItem::query()->where('part_id', $part->id)->whereHas('purchase', fn (Builder $query) => $query->standing())
            ->with('purchase.supplier')->orderByDesc($of('date'))->orderByDesc($of('sequence'));
    }

    /**
     * The last purchase of each product, by its id. For the owner only.
     *
     * @param  list<int>  $partIds
     * @return Collection<int, PurchaseItem>
     */
    public function lastPurchases(array $partIds): Collection
    {
        return PurchaseItem::query()->selectRaw('distinct on (purchase_items.part_id) purchase_items.*')->join('purchases', 'purchases.id', '=', 'purchase_items.purchase_id')
            ->whereNull('purchases.cancelled_at')->whereIn('purchase_items.part_id', $partIds)
            ->orderBy('purchase_items.part_id')->orderByDesc('purchases.date')->orderByDesc('purchases.sequence')
            ->with('purchase.supplier')->get()->keyBy('part_id');
    }

    /**
     * Sales on bills that are not deleted.
     *
     * @return Builder<PartSaleItem>
     */
    public function sales(Part $part): Builder
    {
        $of = fn (string $column) => PartSale::query()->select($column)->whereColumn('part_sales.id', 'part_sale_items.part_sale_id');

        return PartSaleItem::query()->where('part_id', $part->id)->whereHas('sale', fn (Builder $query) => $query->standing())
            ->with('sale')->orderByDesc($of('date'))->orderByDesc('id');
    }
}
