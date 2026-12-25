<?php

use App\Actions\Lists\DeleteListItem;
use App\Actions\Parts\DeletePart;
use App\Actions\Parts\SavePart;
use App\Actions\Parts\SetPartActive;
use App\Enums\ListType;
use App\Enums\LogAction;
use App\Livewire\Parts\PartFormPage;
use App\Livewire\Parts\PartPage;
use App\Livewire\Parts\StockPage;
use App\Models\ActivityLog;
use App\Models\Brand;
use App\Models\Part;
use App\Models\PartCategory;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\QueryException;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;

beforeEach(fn () => $this->actingAs(User::factory()->owner()->create()));

it('adds a product with clean values and logs names instead of ids', function () {
    $part = app(SavePart::class)->handle(partForm(['name' => '  Super   4T ', 'sale_price' => '৬৫০', 'min_stock' => '১.৫']));

    expect($part->fresh())->name->toBe('Super 4T')->sale_price->toBe('650.00')->min_stock->toBe('1.500')
        ->qty_on_hand->toBe('0.000')->stock_value->toBe('0.00')->is_active->toBeTrue();
    expect(ActivityLog::sole())->action->toBe(LogAction::Created)->subject_type->toBe('part')
        ->new_values->toMatchArray(['name' => 'Super 4T', 'category' => 'Mobil', 'brand' => 'Mobil One', 'unit' => 'Bottle']);
});

it('refuses missing or wrong details', function (array $change, string $field) {
    Livewire::test(PartFormPage::class)->set('form', partForm($change))->call('save')->assertHasErrors("form.{$field}");
    expect(Part::count())->toBe(0);
})->with([
    'no name' => [['name' => ' '], 'name'],
    'no category' => [['category_id' => ''], 'category_id'],
    'unknown brand' => [['brand_id' => '99999'], 'brand_id'],
    'no unit' => [['unit_id' => ''], 'unit_id'],
    'no price' => [['sale_price' => '0'], 'sale_price'],
    'wrong low-stock level' => [['min_stock' => '-1'], 'min_stock'],
    'a list' => [['name' => ['x']], 'name'],
]);

it('refuses the same name, brand, grade and size', function () {
    app(SavePart::class)->handle(partForm());

    expect(fn () => app(SavePart::class)->handle(partForm(['name' => 'SUPER  4t', 'grade' => '20w50', 'size' => ' 1 l '])))->toThrow(ValidationException::class);
    app(SavePart::class)->handle(partForm(['size' => '4 L']));
    app(SavePart::class)->handle(partForm(['brand_id' => '']));
    expect(fn () => app(SavePart::class)->handle(partForm(['brand_id' => ''])))->toThrow(ValidationException::class);
    expect(Part::count())->toBe(3);
});

it('takes a sub-category, but not a brand that is for CNG only or an item that is switched off', function () {
    $mobil = PartCategory::query()->create(['name' => 'Oil', 'is_active' => true]);
    $gear = PartCategory::query()->create(['name' => 'Gear oil', 'parent_id' => $mobil->id, 'is_active' => true]);
    $cng = Brand::query()->create(['name' => 'Bajaj', 'used_for' => 'cng', 'is_active' => true]);

    $part = app(SavePart::class)->handle(partForm(['category_id' => (string) $gear->id]));
    expect($part->category_id)->toBe($gear->id);
    expect(fn () => app(SavePart::class)->handle(partForm(['name' => 'B', 'brand_id' => (string) $cng->id])))->toThrow(ValidationException::class);

    $gear->update(['is_active' => false]);
    expect(fn () => app(SavePart::class)->handle(partForm(['name' => 'C', 'category_id' => (string) $gear->id])))->toThrow(ValidationException::class);
    // The product that already has it can still be changed.
    app(SavePart::class)->handle(partForm(['category_id' => (string) $gear->id, 'sale_price' => '700']), $part->id);
    expect($part->fresh()->sale_price)->toBe('700.00');

    Livewire::test(StockPage::class)->set('categoryId', (string) $mobil->id)->assertSee('Super 4T');
});

it('lists low stock first and can show only that', function () {
    $full = Part::factory()->create(['name' => 'Aaa full', 'min_stock' => '5', 'qty_on_hand' => '6', 'stock_value' => '60']);
    $low = Part::factory()->create(['name' => 'Zzz low', 'min_stock' => '5', 'qty_on_hand' => '5', 'stock_value' => '50']);

    Livewire::test(StockPage::class)->assertSeeInOrder([$low->name, $full->name])
        ->set('show', 'low')->assertSee($low->name)->assertDontSee($full->name)
        ->set('show', 'all')->set('search', 'aaa')->assertSee($full->name)->assertDontSee($low->name);
});

it('keeps stock from going below zero in the database', function (string $column) {
    $part = Part::factory()->create();
    expect(fn () => DB::table('parts')->where('id', $part->id)->update([$column => '-1']))->toThrow(QueryException::class);
})->with(['qty_on_hand', 'stock_value']);

it('changes a product from its page and logs what changed', function () {
    $part = app(SavePart::class)->handle(partForm());

    Livewire::test(PartFormPage::class, ['part' => $part])->assertSet('form.min_stock', '5')
        ->set('form.sale_price', '700')->call('save')->confirmNow()->assertHasNoErrors()->assertRedirect(route('parts.stock.show', $part));
    Livewire::test(PartPage::class, ['part' => $part->fresh()])->assertSee('৳700');
    expect(ActivityLog::latest('id')->first())->old_values->toBe(['sale_price' => '650.00'])->new_values->toBe(['sale_price' => '700.00']);
});

it('deletes an unused product, and only switches off a used one', function () {
    Schema::create('test_part_uses', fn (Blueprint $table) => $table->foreignId('part_id')->constrained()->restrictOnDelete());
    $unused = Part::factory()->create();
    $used = Part::factory()->create();
    DB::table('test_part_uses')->insert(['part_id' => $used->id]);

    Livewire::test(PartPage::class, ['part' => $unused])->call('askToDelete')->confirmNow()->assertRedirect(route('parts.stock'));
    expect($unused->fresh())->toBeNull();

    Livewire::test(PartPage::class, ['part' => $used])->call('askToDelete')->confirmNow()->assertHasErrors('item')->call('askToToggle')->confirmNow();
    expect($used->fresh()->is_active)->toBeFalse();
    Livewire::test(StockPage::class)->assertDontSee($used->name)->set('show', 'off')->assertSee($used->name);
});

it('does not delete a category, brand or unit that a product uses', function (ListType $list, string $column) {
    $part = app(SavePart::class)->handle(partForm());
    expect(fn () => app(DeleteListItem::class)->handle($list, $part->{$column}))->toThrow(ValidationException::class);
})->with([[ListType::PartCategories, 'category_id'], [ListType::Brands, 'brand_id'], [ListType::Units, 'unit_id']]);

it('shows a salesman price and quantity but no cost and no edit', function () {
    $part = Part::factory()->create(['sale_price' => '650', 'qty_on_hand' => '7', 'stock_value' => '3437']);
    Livewire::test(StockPage::class)->assertSee('৳3,437');
    $this->actingAs(User::factory()->create());

    foreach ([route('parts.stock'), route('parts.stock.show', $part)] as $address) {
        $this->get($address)->assertOk()->assertSee('৳650')->assertDontSee('3,437')->assertDontSee('3437')->assertDontSee('৳491')->assertDontSee(route('parts.stock.edit', $part));
    }
    expect($part->toArray())->not->toHaveKey('stock_value');
    Livewire::test(PartFormPage::class, ['part' => $part])->assertForbidden();
    Livewire::test(PartFormPage::class)->assertForbidden();
    expect(fn () => app(SavePart::class)->handle(partForm()))->toThrow(AuthorizationException::class)
        ->and(fn () => app(DeletePart::class)->handle($part->id))->toThrow(AuthorizationException::class)
        ->and(fn () => app(SetPartActive::class)->handle($part->id, false))->toThrow(AuthorizationException::class);
});

it('takes an optional product code that belongs to one product only', function () {
    $part = app(SavePart::class)->handle(partForm(['code' => ' ab-৮৯০ ']));
    app(SavePart::class)->handle(partForm(['size' => '4 L', 'code' => '']));
    app(SavePart::class)->handle(partForm(['size' => '5 L']));

    expect($part->fresh()->code)->toBe('ab-890')->and(Part::query()->whereNull('code')->count())->toBe(0)
        ->and(ActivityLog::query()->oldest('id')->first()->new_values)->toMatchArray(['code' => 'ab-890'])
        ->and(Part::query()->search('AB-890')->sole()->id)->toBe($part->id)
        ->and(Part::query()->search('AB-৮৯০')->sole()->id)->toBe($part->id);

    Livewire::test(PartFormPage::class)->set('form', partForm(['size' => '20 L', 'code' => 'AB-890']))->call('save')->confirmNow()
        ->assertHasErrors('form.code')->assertHasNoErrors('form.name');
    Livewire::test(PartFormPage::class, ['part' => $part])->assertSet('form.code', 'ab-890')
        ->set('form.code', 'X1')->call('save')->confirmNow()->assertHasNoErrors();
    Livewire::test(PartPage::class, ['part' => $part->fresh()])->assertSee('X1');
    expect(ActivityLog::latest('id')->first())->old_values->toBe(['code' => 'ab-890'])->new_values->toBe(['code' => 'X1']);
});

it('refuses a code that is too long or has a star, which stands for a quantity', function (string $code) {
    Livewire::test(PartFormPage::class)->set('form', partForm(['code' => $code]))->call('save')->assertHasErrors('form.code');
})->with([str_repeat('1', 41), '5*890']);

it('gives a product its own code when none is typed', function () {
    $part = app(SavePart::class)->handle(partForm());
    $code = sprintf('M-%04d', $part->id);

    expect($part->code)->toBe($code)->and(ActivityLog::latest('id')->first()->new_values)->toMatchArray(['code' => $code]);
    Livewire::test(PartFormPage::class)->assertDontSee('form.code');
    Livewire::test(PartFormPage::class, ['part' => $part])->assertSeeHtml('id="form.code"')->set('form.code', '')->call('save')->confirmNow()->assertHasNoErrors();
    expect($part->fresh()->code)->toBe($code);
    Livewire::test(PartPage::class, ['part' => $part->fresh()])->assertSee($code)->assertSeeHtml('<svg role="img" aria-label="'.$code.'"');
    $this->get(route('parts.stock'))->assertSee($code);
});

it('takes another code when somebody typed the next one by hand', function () {
    $typed = app(SavePart::class)->handle(partForm(['code' => 'X']));
    app(SavePart::class)->handle(partForm(['size' => '4 L', 'code' => sprintf('m-%04d', $typed->id + 2)]));

    expect(app(SavePart::class)->handle(partForm(['size' => '5 L']))->code)->toBe(sprintf('M-%04d-2', $typed->id + 2));
});

it('gives a code to every product that has none', function () {
    $parts = Part::factory()->count(2)->create(['code' => null]);
    $kept = Part::factory()->create(['code' => sprintf('M-%04d', $parts[1]->id)]);
    (require database_path('migrations/2027_01_01_000100_give_every_part_a_code.php'))->up();

    expect($parts[0]->fresh()->code)->toBe(sprintf('M-%04d', $parts[0]->id))->and($parts[1]->fresh()->code)->toBe(sprintf('M-%04d-2', $parts[1]->id))
        ->and($kept->fresh()->code)->toBe($kept->code);
});
