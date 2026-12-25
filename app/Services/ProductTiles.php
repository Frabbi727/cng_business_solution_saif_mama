<?php

namespace App\Services;

use App\Enums\ProductKind;
use App\Models\Part;
use App\Models\PartCategory;
use App\Models\PartSale;
use App\Models\PartSaleItem;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * The products to tap on the sales page. Those that differ only in size share one tile.
 */
class ProductTiles
{
    /** How many products count as frequent, and over how many days. */
    private const FREQUENT = 20;

    private const FREQUENT_DAYS = 90;

    /**
     * @param  int|null  $categoryId  with its sub-categories, null for every category
     * @return Collection<int, array{key: string, name: string, brand: ?string, grade: ?string, parts: Collection<int, Part>}>
     */
    public function for(ProductKind $kind, ?int $categoryId, string $search, int $limit = 60): Collection
    {
        $parts = $this->parts($kind)->search($search)
            ->when($categoryId !== null, fn (Builder $query) => $query->whereHas('category',
                fn (Builder $category) => $category->where(fn (Builder $category) => $category->whereKey($categoryId)->orWhere('parent_id', $categoryId))));

        return $this->tiles($parts->orderBy('name')->orderBy('id')->get())->take($limit)->values();
    }

    /**
     * The products on the most bills of late, most first.
     *
     * @return Collection<int, array{key: string, name: string, brand: ?string, grade: ?string, parts: Collection<int, Part>}>
     */
    public function frequent(ProductKind $kind): Collection
    {
        $ids = PartSaleItem::query()->toBase()
            ->whereIn('part_sale_id', PartSale::query()->standing()->where('date', '>=', CarbonImmutable::today()->subDays(self::FREQUENT_DAYS)->toDateString())->select('id'))
            ->whereIn('part_id', Part::query()->offered()->ofKind($kind)->select('id'))
            ->groupBy('part_id')->orderByRaw('count(distinct part_sale_id) desc')->orderBy('part_id')->limit(self::FREQUENT)->pluck('part_id')->all();
        $parts = $this->parts($kind)->whereKey($ids)->get()->sortBy(fn (Part $part): int => (int) array_search($part->id, $ids, true));

        return $this->tiles($parts)->values();
    }

    /**
     * The categories that have products to sell.
     *
     * @return array<int, string>
     */
    public function categories(ProductKind $kind): array
    {
        return PartCategory::query()->whereIn('id', Part::query()->offered()->ofKind($kind)->select('category_id'))->orderBy('name')->pluck('name', 'id')->all();
    }

    /**
     * @return Builder<Part>
     */
    private function parts(ProductKind $kind): Builder
    {
        return Part::query()->offered()->ofKind($kind)->with(['brand', 'unit']);
    }

    /**
     * @param  EloquentCollection<int, Part>  $parts
     * @return Collection<int, array{key: string, name: string, brand: ?string, grade: ?string, parts: Collection<int, Part>}>
     */
    private function tiles(EloquentCollection $parts): Collection
    {
        return $parts->toBase()
            ->groupBy(fn (Part $part): string => implode('|', [$part->brand_id, Str::lower($part->name), Str::lower((string) $part->grade)]))
            ->map(fn (Collection $sizes): array => [
                'key' => 'tile-'.$sizes->min('id'),
                'name' => $sizes->first()->name,
                'brand' => $sizes->first()->brand?->name,
                'grade' => $sizes->first()->grade,
                'parts' => $sizes->sortBy(fn (Part $part): float => (float) $part->sale_price)->values(),
            ])->values();
    }
}
