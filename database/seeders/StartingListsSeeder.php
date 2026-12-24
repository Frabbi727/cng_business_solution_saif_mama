<?php

namespace Database\Seeders;

use App\Models\ExpenseCategory;
use App\Models\Unit;
use App\Support\BanglaText;
use Illuminate\Database\Seeder;

/**
 * Common names to begin with. The owner can change them, so a list that has items is left alone.
 */
class StartingListsSeeder extends Seeder
{
    public function run(): void
    {
        $lists = [
            Unit::class => ['পিস', 'সেট', 'জোড়া', 'লিটার', 'বোতল', 'কেজি'],
            ExpenseCategory::class => ['দোকান ভাড়া', 'বিদ্যুৎ বিল', 'স্টাফের বেতন', 'চা-নাস্তা', 'যাতায়াত', 'মেরামত', 'অন্যান্য'],
        ];

        foreach ($lists as $model => $names) {
            if ($model::query()->when($model === ExpenseCategory::class, fn ($query) => $query->where('is_system', false))->exists()) {
                continue;
            }

            foreach ($names as $name) {
                $model::query()->create(['name' => BanglaText::normalize($name), 'is_active' => true]);
            }
        }
    }
}
