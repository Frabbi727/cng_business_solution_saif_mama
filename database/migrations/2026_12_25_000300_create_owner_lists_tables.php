<?php

use App\Enums\BrandUse;
use App\Support\EnumConstraint;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Table name and the column a name must be unique within. */
    private const TABLES = [
        'brands' => null,
        'cng_models' => 'brand_id',
        'cng_colors' => null,
        'part_categories' => 'parent_id',
        'units' => null,
        'expense_categories' => null,
    ];

    public function up(): void
    {
        foreach (self::TABLES as $name => $parent) {
            Schema::create($name, function (Blueprint $table) use ($name): void {
                $table->id();
                $table->string('name', 80);

                match ($name) {
                    'brands' => $table->string('used_for', 10),
                    'cng_models' => $table->foreignId('brand_id')->constrained()->restrictOnDelete(),
                    'part_categories' => $table->foreignId('parent_id')->nullable()->index()->constrained('part_categories')->restrictOnDelete(),
                    default => null,
                };

                $table->boolean('is_active')->default(true);
                $table->timestamps();
            });

            $within = $parent === null ? '' : "coalesce({$parent}, 0), ";
            DB::statement("create unique index {$name}_name_unique on {$name} ({$within}lower(btrim(regexp_replace(name, '\\s+', ' ', 'g'))))");
        }

        EnumConstraint::apply('brands', 'used_for', BrandUse::class);
    }

    public function down(): void
    {
        foreach (array_reverse(array_keys(self::TABLES)) as $name) {
            Schema::dropIfExists($name);
        }
    }
};
