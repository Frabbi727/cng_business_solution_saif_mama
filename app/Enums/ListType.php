<?php

namespace App\Enums;

use App\Models\Brand;
use App\Models\ChargeType;
use App\Models\CngColor;
use App\Models\CngModel;
use App\Models\ExpenseCategory;
use App\Models\ListItem;
use App\Models\PartCategory;
use App\Models\Unit;

/**
 * The lists the owner manages.
 */
enum ListType: string
{
    case Brands = 'brands';
    case CngModels = 'cng_models';
    case CngColors = 'cng_colors';
    case PartCategories = 'part_categories';
    case Units = 'units';
    case ExpenseCategories = 'expense_categories';
    case ChargeTypes = 'charge_types';

    public function label(): string
    {
        return __($this->labelKey());
    }

    public function labelKey(): string
    {
        return 'enums.list_type.'.$this->value;
    }

    /**
     * @return class-string<ListItem>
     */
    public function model(): string
    {
        return match ($this) {
            self::Brands => Brand::class,
            self::CngModels => CngModel::class,
            self::CngColors => CngColor::class,
            self::PartCategories => PartCategory::class,
            self::Units => Unit::class,
            self::ExpenseCategories => ExpenseCategory::class,
            self::ChargeTypes => ChargeType::class,
        };
    }

    /**
     * The column that holds the item this one belongs under.
     */
    public function parentColumn(): ?string
    {
        return match ($this) {
            self::CngModels => 'brand_id',
            self::PartCategories => 'parent_id',
            default => null,
        };
    }
}
