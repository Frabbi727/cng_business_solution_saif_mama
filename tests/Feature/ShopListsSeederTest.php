<?php

use App\Enums\BrandUse;
use App\Models\Brand;
use App\Models\CngColor;
use App\Models\CngModel;
use App\Models\JournalEntry;
use App\Models\Part;
use App\Models\PartCategory;
use App\Models\Unit;
use App\Models\User;
use Database\Seeders\ShopListsSeeder;

beforeEach(fn () => $this->owner = User::factory()->owner()->create());

it('fills only the lists, and adds nothing the second time', function () {
    $this->seed(ShopListsSeeder::class);
    $counts = fn (): array => [Brand::count(), PartCategory::count(), Unit::count(), CngModel::count(), CngColor::count()];

    expect($counts())->toBe([30, 5, 3, 2, 1])->and(Unit::query()->orderBy('id')->pluck('name')->all())->toBe(['Piece', 'Bottle', 'Litre'])
        ->and(Brand::query()->with('cngModels')->whereIn('name', ['Bajaj', 'TVS'])->orderBy('id')->get()->map(fn (Brand $brand): string => $brand->name.' '.$brand->cngModels->sole()->name)->all())->toBe(['Bajaj RE 4S', 'TVS King'])
        ->and(Part::count())->toBe(0)->and(JournalEntry::count())->toBe(0)->and(auth()->check())->toBeFalse();

    $this->seed(ShopListsSeeder::class);
    expect($counts())->toBe([30, 5, 3, 2, 1]);
});

it('leaves what the shop has as it is', function () {
    Unit::query()->create(['name' => 'বোতল', 'is_active' => false]);
    $mobil = Brand::query()->create(['name' => 'mobil', 'used_for' => BrandUse::Parts, 'is_active' => false]);
    Brand::query()->create(['name' => 'TVS', 'used_for' => BrandUse::Parts, 'is_active' => true]);

    $this->seed(ShopListsSeeder::class);
    expect($mobil->fresh()->is_active)->toBeFalse()->and(Brand::query()->whereRaw("lower(name) = 'mobil'")->count())->toBe(1)
        ->and(Unit::query()->where('name', 'Bottle')->exists())->toBeFalse()->and(CngModel::count())->toBe(1);
});

it('adds nothing to a shop without an owner', function () {
    $this->owner->forceFill(['is_active' => false])->save();
    $this->seed(ShopListsSeeder::class);
    expect(Brand::count())->toBe(0);
});
