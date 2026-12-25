<?php

namespace Database\Factories;

use App\Models\Part;
use App\Models\PartCategory;
use App\Models\Unit;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Part>
 */
class PartFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => 'Part '.fake()->unique()->numerify('######'),
            'category_id' => fn (): int => PartCategory::query()->firstOrCreate(['name' => 'Mobil'], ['is_active' => true])->id,
            'unit_id' => fn (): int => Unit::query()->firstOrCreate(['name' => 'Piece'], ['is_active' => true])->id,
            'sale_price' => '650',
            'min_stock' => '0',
            'qty_on_hand' => '0',
            'stock_value' => '0',
            'is_active' => true,
        ];
    }
}
