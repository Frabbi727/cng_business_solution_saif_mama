<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('parts', function (Blueprint $table): void {
            $table->id();
            $table->string('name', 80);
            $table->foreignId('category_id')->index()->constrained('part_categories')->restrictOnDelete();
            $table->foreignId('brand_id')->nullable()->index()->constrained()->restrictOnDelete();
            $table->foreignId('unit_id')->index()->constrained()->restrictOnDelete();
            $table->string('grade', 40)->nullable();
            $table->string('size', 40)->nullable();
            $table->decimal('sale_price', 14, 2);
            $table->decimal('min_stock', 12, 3)->default(0);
            $table->decimal('qty_on_hand', 12, 3)->default(0);
            $table->decimal('stock_value', 14, 2)->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        $clean = fn (string $column): string => "lower(btrim(regexp_replace(coalesce({$column}, ''), '\\s+', ' ', 'g')))";
        DB::statement("create unique index parts_product_unique on parts (coalesce(brand_id, 0), {$clean('name')}, {$clean('grade')}, {$clean('size')})");
        DB::statement('alter table parts add constraint parts_stock_check check (qty_on_hand >= 0 and stock_value >= 0)');
        DB::statement('alter table parts add constraint parts_price_check check (sale_price > 0 and min_stock >= 0)');
    }

    public function down(): void
    {
        Schema::dropIfExists('parts');
    }
};
