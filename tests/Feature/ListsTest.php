<?php

use App\Actions\Lists\DeleteListItem;
use App\Actions\Lists\SaveListItem;
use App\Actions\Lists\ToggleListItem;
use App\Enums\ListType;
use App\Enums\LogAction;
use App\Livewire\Settings\ListsPage;
use App\Models\ActivityLog;
use App\Models\Brand;
use App\Models\CngModel;
use App\Models\ExpenseCategory;
use App\Models\PartCategory;
use App\Models\Unit;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;

beforeEach(fn () => $this->actingAs(User::factory()->owner()->create()));

function saveItem(ListType $list, array $data, ?int $id = null)
{
    return app(SaveListItem::class)->handle($list, $data, $id);
}

it('adds, renames, switches off and deletes an item in every list', function (ListType $list) {
    $data = ['name' => 'First', 'used_for' => 'cng'];
    $data['parent_id'] = $list === ListType::CngModels ? saveItem(ListType::Brands, ['name' => 'Bajaj', 'used_for' => 'cng'])->id : null;

    $item = saveItem($list, $data);
    expect($item->fresh())->name->toBe('First')->is_active->toBeTrue();

    saveItem($list, [...$data, 'name' => 'Second'], $item->id);
    expect($item->fresh()->name)->toBe('Second');

    app(ToggleListItem::class)->handle($list, $item->id);
    expect($item->fresh()->is_active)->toBeFalse();

    app(DeleteListItem::class)->handle($list, $item->id);
    expect($item->fresh())->toBeNull();

    $logs = ActivityLog::where('subject_type', $item->getMorphClass())->where('subject_id', $item->id)->orderBy('id')->get();
    expect($logs->pluck('action')->all())->toBe([LogAction::Created, LogAction::Updated, LogAction::Updated, LogAction::Deleted])
        ->and($logs[1]->old_values)->toBe(['name' => 'First'])
        ->and($logs[1]->new_values)->toBe(['name' => 'Second'])
        ->and($logs[2]->new_values)->toBe(['is_active' => false])
        ->and($logs[3]->old_values)->toMatchArray(['name' => 'Second'])
        ->and($logs[0]->summary())->toContain('First')->toContain($list->label());
})->with(ListType::cases());

it('refuses the same name in capitals, extra spaces or another Bangla spelling form', function (string $first, string $second) {
    saveItem(ListType::Units, ['name' => $first]);

    expect(fn () => saveItem(ListType::Units, ['name' => $second]))->toThrow(ValidationException::class);
    expect(Unit::count())->toBe(1);
})->with([
    ['Bajaj', ' bajaj '], ['Two Stroke', "TWO \t  stroke"],
    'composed and split letters' => ["\u{09DF}", "\u{09AF}\u{09BC}"],
]);

it('refuses a duplicate even when it skips the app', function () {
    saveItem(ListType::Units, ['name' => 'Piece']);

    expect(fn () => DB::table('units')->insert(['name' => '  PIECE ']))->toThrow(QueryException::class);
});

it('allows one name under two different parents, but not twice under one', function () {
    $oil = saveItem(ListType::PartCategories, ['name' => 'Oil']);
    $brake = saveItem(ListType::PartCategories, ['name' => 'Brake']);

    saveItem(ListType::PartCategories, ['name' => 'Rear', 'parent_id' => $oil->id]);
    saveItem(ListType::PartCategories, ['name' => 'Rear', 'parent_id' => $brake->id]);

    expect(fn () => saveItem(ListType::PartCategories, ['name' => 'rear', 'parent_id' => $oil->id]))->toThrow(ValidationException::class);
    expect(PartCategory::where('name', 'Rear')->count())->toBe(2);
});

it('refuses a sub-category under a sub-category', function () {
    $oil = saveItem(ListType::PartCategories, ['name' => 'Oil']);
    $engine = saveItem(ListType::PartCategories, ['name' => 'Engine oil', 'parent_id' => $oil->id]);

    expect(fn () => saveItem(ListType::PartCategories, ['name' => '20W50', 'parent_id' => $engine->id]))->toThrow(ValidationException::class);
});

it('needs a CNG brand for a CNG model', function () {
    $partsBrand = saveItem(ListType::Brands, ['name' => 'Mobil', 'used_for' => 'parts']);

    expect(fn () => saveItem(ListType::CngModels, ['name' => 'RE', 'parent_id' => $partsBrand->id]))->toThrow(ValidationException::class)
        ->and(fn () => saveItem(ListType::CngModels, ['name' => 'RE']))->toThrow(ValidationException::class);
});

it('keeps a brand usable for CNG while it has CNG models', function () {
    $brand = saveItem(ListType::Brands, ['name' => 'Bajaj', 'used_for' => 'both']);
    saveItem(ListType::CngModels, ['name' => 'RE', 'parent_id' => $brand->id]);

    expect(fn () => saveItem(ListType::Brands, ['name' => 'Bajaj', 'used_for' => 'parts'], $brand->id))->toThrow(ValidationException::class);
    expect($brand->fresh()->used_for->value)->toBe('both');
});

it('does not delete an item in use, but can switch it off', function () {
    $brand = saveItem(ListType::Brands, ['name' => 'Bajaj', 'used_for' => 'cng']);
    saveItem(ListType::CngModels, ['name' => 'RE', 'parent_id' => $brand->id]);

    expect(fn () => app(DeleteListItem::class)->handle(ListType::Brands, $brand->id))->toThrow(ValidationException::class);
    expect(ActivityLog::where('action', LogAction::Deleted)->exists())->toBeFalse();

    app(ToggleListItem::class)->handle(ListType::Brands, $brand->id);
    expect(Brand::active()->count())->toBe(0)->and(CngModel::count())->toBe(1);
});

it('works through the page, asking before each change', function () {
    $page = Livewire::test(ListsPage::class)->set('tab', 'units')->set('form.name', 'Bottle')->call('save');
    expect(Unit::count())->toBe(0);
    $page->call('confirmed')->assertSet('form.name', '')->assertSee('Bottle');

    $id = Unit::sole()->id;
    $page->call('edit', $id)->assertSet('form.name', 'Bottle')->set('form.name', 'Big bottle')->call('save')->call('confirmed');
    expect(Unit::sole()->name)->toBe('Big bottle');

    $page->call('askToToggle', $id)->call('confirmed');
    expect(Unit::sole()->is_active)->toBeFalse();

    $page->call('askToDelete', $id)->call('confirmed');
    expect(Unit::count())->toBe(0);
});

it('shows a clear message on the page for a duplicate', function () {
    saveItem(ListType::Units, ['name' => 'Bottle']);

    Livewire::test(ListsPage::class)->set('tab', 'units')->set('form.name', 'BOTTLE')->call('save')->call('confirmed')->assertHasErrors('form.name');
});

it('finds items by name and shows 25 at a time', function () {
    foreach (range(1, 30) as $number) {
        saveItem(ListType::Units, ['name' => sprintf('Unit %02d', $number)]);
    }

    Livewire::test(ListsPage::class)->set('tab', 'units')
        ->assertSee('Unit 25')->assertDontSee('Unit 26')
        ->call('gotoPage', 2)->assertSee('Unit 26')->assertDontSee('Unit 25')
        ->set('search', 'unit 03')->assertSee('Unit 03')->assertDontSee('Unit 26')
        ->set('search', '%')->assertDontSee('Unit 03');
});

it('refuses a salesman', function () {
    $this->actingAs(User::factory()->salesman()->create());

    $this->get(route('settings.lists'))->assertForbidden();
    Livewire::test(ListsPage::class)->assertForbidden();
    expect(fn () => saveItem(ListType::Units, ['name' => 'X']))->toThrow(AuthorizationException::class)
        ->and(fn () => app(ToggleListItem::class)->handle(ListType::Units, 1))->toThrow(AuthorizationException::class)
        ->and(fn () => app(DeleteListItem::class)->handle(ListType::Units, 1))->toThrow(AuthorizationException::class);
});

it('starts with common units and expense categories, and never brings back deleted ones', function () {
    $this->seed(DatabaseSeeder::class);
    expect(Unit::pluck('name')->all())->toContain('পিস', 'লিটার')
        ->and(ExpenseCategory::pluck('name')->all())->toContain('দোকান ভাড়া', 'বিদ্যুৎ বিল');

    Unit::where('name', 'পিস')->delete();
    $this->seed(DatabaseSeeder::class);
    expect(Unit::where('name', 'পিস')->exists())->toBeFalse();
});
