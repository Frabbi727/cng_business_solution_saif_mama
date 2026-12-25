<?php

use App\Actions\Lists\SaveListItem;
use App\Enums\ListType;
use App\Enums\ProductKind;
use App\Livewire\Parts\CountPage;
use App\Livewire\Parts\SellPage;
use App\Livewire\Settings\ListsPage;
use App\Livewire\Settings\MoneyRulesPage;
use App\Models\ActivityLog;
use App\Models\Part;
use App\Models\PartCategory;
use App\Models\ShopSetting;
use App\Models\User;
use App\Services\AccountsChecker;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;

beforeEach(fn () => $this->actingAs(User::factory()->owner()->create()));

function sellSpareParts(bool $isOn = true): void
{
    ShopSetting::current()->update(['sells_spare_parts' => $isOn]);
}

function sparePart(array $values = []): Part
{
    $category = PartCategory::query()->firstOrCreate(['name' => 'Brakes'], ['kind' => ProductKind::Spare, 'is_active' => true]);

    return Part::factory()->create(['name' => 'Brake shoe', 'category_id' => $category->id, ...$values]);
}

it('makes old main categories Mobil, and leaves sub-categories to follow them', function () {
    $migration = require database_path('migrations/2026_12_28_000100_add_kind_to_part_categories_and_shop_settings.php');
    $migration->down();
    $main = DB::table('part_categories')->insertGetId(['name' => 'LUBRICANT', 'is_active' => true]);
    $sub = DB::table('part_categories')->insertGetId(['name' => 'SHELL', 'parent_id' => $main, 'is_active' => true]);
    $migration->up();

    expect(DB::table('part_categories')->where('id', $main)->value('kind'))->toBe('mobil')
        ->and(DB::table('part_categories')->where('id', $sub)->value('kind'))->toBeNull()
        ->and(PartCategory::find($sub)->kind())->toBe(ProductKind::Mobil)
        ->and(ShopSetting::current()->sells_spare_parts)->toBeFalse();
});

it('lets a sub-category follow a change of its main category', function () {
    sellSpareParts();
    $main = PartCategory::query()->create(['name' => 'Brakes', 'is_active' => true]);
    $sub = PartCategory::query()->create(['name' => 'Rear', 'parent_id' => $main->id, 'is_active' => true]);
    $part = Part::factory()->create(['category_id' => $sub->id]);
    expect(Part::query()->ofKind(ProductKind::Mobil)->pluck('id')->all())->toBe([$part->id]);

    app(SaveListItem::class)->handle(ListType::PartCategories, ['name' => 'Brakes', 'kind' => 'spare'], $main->id);

    expect($sub->fresh()->kind())->toBe(ProductKind::Spare)
        ->and(Part::query()->ofKind(ProductKind::Spare)->pluck('id')->all())->toBe([$part->id])
        ->and(Part::query()->ofKind(ProductKind::Mobil)->exists())->toBeFalse()
        ->and(ActivityLog::latest('id')->first())->old_values->toBe(['kind' => 'mobil'])->new_values->toBe(['kind' => 'spare'])
        ->and(ActivityLog::latest('id')->first()->changes()[0])->toMatchArray(['old' => __('enums.product_kind.mobil'), 'new' => __('enums.product_kind.spare')]);
});

it('keeps the kind on main categories only, even outside the app', function () {
    $main = PartCategory::query()->create(['name' => 'Oil', 'is_active' => true]);

    expect(fn () => DB::transaction(fn () => DB::table('part_categories')->insert(['name' => 'Gear', 'parent_id' => $main->id, 'kind' => 'spare'])))->toThrow(QueryException::class);
    expect(fn () => DB::transaction(fn () => DB::table('part_categories')->insert(['name' => 'Tyre'])))->toThrow(QueryException::class);
});

it('buys, sells, returns and counts Mobil with spare parts switched off', function () {
    $mobil = Part::factory()->create();
    buyParts([partRow($mobil, '10', '5000')]);
    $sale = sellParts([saleRow($mobil, '3', '650')], ['paid_now' => '1950']);
    returnParts($sale, [returnRow($mobil, '1', '650')]);

    expect($mobil->fresh()->qty_on_hand)->toBe('8.000')->and(app(AccountsChecker::class)->record()->passed)->toBeTrue();
    Livewire::test(CountPage::class)->set('partSearch', $mobil->name)->assertViewHas('found', fn ($found) => $found->contains($mobil));
});

it('offers spare parts only while they are sold', function (string $page) {
    $spare = sparePart(['qty_on_hand' => '5', 'stock_value' => '500']);
    $off = Part::factory()->create(['name' => 'Brake oil', 'is_active' => false]);

    expect(Part::query()->offered()->pluck('id')->all())->toBe([]);
    Livewire::test($page)->set('partSearch', 'Brake')->assertViewHas('found', fn ($found) => $found->isEmpty());

    sellSpareParts();
    expect(Part::query()->offered()->pluck('id')->all())->toBe([$spare->id])->not->toContain($off->id);
    Livewire::test($page)->set('partSearch', 'Brake')->assertViewHas('found', fn ($found) => $found->contains($spare));
})->with([SellPage::class, CountPage::class]);

it('does not switch spare parts off while some are in stock', function () {
    sellSpareParts();
    $spare = sparePart(['qty_on_hand' => '1', 'stock_value' => '100']);

    Livewire::test(MoneyRulesPage::class)->assertSet('form.sells_spare_parts', true)
        ->set('form.sells_spare_parts', false)->call('save')->confirmNow()->assertHasErrors('form.sells_spare_parts');
    expect(ShopSetting::current()->sells_spare_parts)->toBeTrue();

    $spare->update(['qty_on_hand' => '0', 'stock_value' => '0']);
    Livewire::test(MoneyRulesPage::class)->set('form.sells_spare_parts', false)->call('save')->confirmNow()->assertHasNoErrors();
    expect(ShopSetting::current()->sells_spare_parts)->toBeFalse()
        ->and(ActivityLog::latest('id')->first()->new_values)->toBe(['sells_spare_parts' => false]);
});

it('asks for the kind of a main category only while spare parts are sold', function () {
    $page = Livewire::test(ListsPage::class, ['tab' => 'part_categories'])->set('tab', ListType::PartCategories->value)->call('openForm')->assertDontSeeHtml('id="form.kind"');
    $page->set('form.name', 'Oil')->call('save')->confirmNow()->assertHasNoErrors();
    expect(PartCategory::sole()->kind())->toBe(ProductKind::Mobil);
    expect(fn () => app(SaveListItem::class)->handle(ListType::PartCategories, ['name' => 'Tyres', 'kind' => 'spare']))->toThrow(ValidationException::class);

    sellSpareParts();
    Livewire::test(ListsPage::class)->set('tab', ListType::PartCategories->value)->call('openForm')->assertSeeHtml('id="form.kind"')
        ->set('form.name', 'Tyres')->set('form.kind', 'spare')->call('save')->confirmNow()->assertHasNoErrors()
        ->call('openForm')->set('form.parent_id', (string) PartCategory::firstWhere('name', 'Tyres')->id)->assertDontSeeHtml('id="form.kind"')
        ->set('form.name', 'Front')->call('save')->confirmNow()->assertHasNoErrors();
    expect(PartCategory::firstWhere('name', 'Front'))->kind->toBeNull()->kind()->toBe(ProductKind::Spare);
});
