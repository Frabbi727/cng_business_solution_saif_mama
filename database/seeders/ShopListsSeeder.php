<?php

namespace Database\Seeders;

use App\Actions\Lists\SaveListItem;
use App\Enums\BrandUse;
use App\Enums\ListType;
use App\Enums\ProductKind;
use App\Enums\UserRole;
use App\Models\Brand;
use App\Models\CngColor;
use App\Models\CngModel;
use App\Models\PartCategory;
use App\Models\Unit;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

/**
 * Fills the lists of the shop: oil brands sold in Bangladesh, categories, units, and the CNG brands, models and colour.
 * No products, people or money.
 *
 * Safe on the live shop and safe to run again: it only adds what is missing and never changes an item.
 * Run by hand: php artisan db:seed --class=ShopListsSeeder --force
 */
class ShopListsSeeder extends Seeder
{
    private const OIL_BRANDS = [
        'Mobil', 'Shell', 'Castrol', 'Havoline', 'Total', 'Gulf', 'BP', 'Servo', 'Petronas', 'Eneos', 'Idemitsu', 'Motul', 'Fuchs', 'Omera', 'BNO',
        'Kixx', 'Lubrex', 'Rapide', 'Valvoline', 'Yamalube', 'Repsol', 'Saudi Extreme', 'Liqui Moly', 'Mannol', 'Bizol', 'Champion', 'PTT', 'Q8',
    ];

    private const CATEGORIES = ['Engine oil', 'Gear oil', 'Brake oil', 'Coolant', 'Grease'];

    /** Every name the shop may already use. The first one is given to a new item. */
    private const UNITS = [['Piece', 'পিস'], ['Bottle', 'বোতল'], ['Litre', 'Liter', 'লিটার']];

    private const COLORS = [['Green', 'সবুজ']];

    /** Brand of the CNG => models. */
    private const CNGS = ['Bajaj' => ['RE 4S'], 'TVS' => ['King']];

    public function run(): void
    {
        $owner = User::query()->where('role', UserRole::SuperAdmin)->where('is_active', true)->orderBy('id')->first();

        if ($owner === null) {
            $this->command?->warn('Nothing added: the shop has no owner yet.');

            return;
        }

        $before = Auth::user();
        Auth::setUser($owner);

        try {
            DB::transaction($this->fill(...));
        } finally {
            $before === null ? Auth::forgetUser() : Auth::setUser($before);
        }
    }

    private function fill(): void
    {
        foreach (self::OIL_BRANDS as $name) {
            $this->idOf(ListType::Brands, Brand::query(), [$name], ['used_for' => BrandUse::Parts->value]);
        }

        foreach (self::CATEGORIES as $name) {
            $this->idOf(ListType::PartCategories, PartCategory::query(), [$name], ['kind' => ProductKind::Mobil->value]);
        }

        foreach (self::UNITS as $names) {
            $this->idOf(ListType::Units, Unit::query(), $names);
        }

        foreach (self::COLORS as $names) {
            $this->idOf(ListType::CngColors, CngColor::query(), $names);
        }

        foreach (self::CNGS as $name => $models) {
            $brand = $this->idOf(ListType::Brands, Brand::query(), [$name], ['used_for' => BrandUse::Cng->value]);

            // The owner may use this brand for oil only. Then it has no models.
            if (Brand::query()->findOrFail($brand)->used_for === BrandUse::Parts) {
                continue;
            }

            foreach ($models as $model) {
                $this->idOf(ListType::CngModels, CngModel::query()->where('brand_id', $brand), [$model], ['parent_id' => $brand]);
            }
        }
    }

    /**
     * The item with one of these names, added when the shop has none.
     *
     * @param  Builder<covariant Model>  $query
     * @param  list<string>  $names
     * @param  array<string, mixed>  $data
     */
    private function idOf(ListType $list, Builder $query, array $names, array $data = []): int
    {
        return $query->whereIn(DB::raw('lower(name)'), array_map(mb_strtolower(...), $names))->orderBy('id')->value('id')
            ?? app(SaveListItem::class)->handle($list, ['name' => $names[0], ...$data])->id;
    }
}
