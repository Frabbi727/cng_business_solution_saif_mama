<?php

namespace App\Livewire\Concerns;

use App\Enums\BrandUse;
use App\Enums\ProductKind;
use App\Models\Brand;
use App\Models\Part;
use App\Models\PartCategory;
use App\Models\ShopSetting;
use App\Models\Unit;

/**
 * The boxes for a new or changed product, and the choices in them.
 */
trait HasPartForm
{
    private const EMPTY_PART = ['name' => '', 'category_id' => '', 'brand_id' => '', 'unit_id' => '', 'grade' => '', 'size' => '', 'code' => '', 'sale_price' => '', 'min_stock' => ''];

    /** @var array<string, mixed> */
    public array $form = self::EMPTY_PART;

    /**
     * Items in use stay in the list when they are switched off.
     *
     * @return array{categories: array<int|string, string>, brands: array<int|string, string>, units: array<int|string, string>}
     */
    protected function partChoices(?Part $part = null): array
    {
        $offered = fn ($query, ?int $current) => $query->where(fn ($query) => $query->where('is_active', true)->orWhere('id', $current))->orderBy('name');
        $categories = $offered(PartCategory::query()->with('parent')->when(! ShopSetting::current()->sells_spare_parts, fn ($query) => $query->where(fn ($query) => $query->ofKind(ProductKind::Mobil)->orWhere('id', $part?->category_id))), $part?->category_id)->get()
            ->mapWithKeys(fn (PartCategory $category): array => [$category->id => $category->fullName()])->sort()->all();

        return [
            'categories' => ['' => __('settings.choose')] + $categories,
            'brands' => ['' => __('common.none')] + $offered(Brand::query()->whereIn('used_for', [BrandUse::Parts, BrandUse::Both]), $part?->brand_id)->pluck('name', 'id')->all(),
            'units' => ['' => __('settings.choose')] + $offered(Unit::query(), $part?->unit_id)->pluck('name', 'id')->all(),
        ];
    }
}
