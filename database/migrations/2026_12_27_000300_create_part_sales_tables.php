<?php

use App\Enums\DiscountType;
use App\Enums\OperationType;
use App\Support\DocumentColumns;
use App\Support\EnumConstraint;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        EnumConstraint::apply('operations', 'type', OperationType::class);

        $discount = function (Blueprint $table): void {
            $table->string('discount_type', 10)->nullable();
            $table->decimal('discount_value', 14, 2)->default(0);
            $table->decimal('discount_amount', 14, 2)->default(0);
        };

        Schema::create('part_sales', function (Blueprint $table) use ($discount): void {
            $table->id();
            $table->string('sale_no', 20)->unique();
            $table->foreignId('customer_id')->nullable()->index()->constrained()->restrictOnDelete();
            $discount($table);
            $table->decimal('total', 14, 2);
            $table->decimal('paid_now', 14, 2)->default(0);
            DocumentColumns::sequence($table);
            DocumentColumns::add($table);
        });
        EnumConstraint::apply('part_sales', 'discount_type', DiscountType::class);
        DocumentColumns::check('part_sales');
        DB::statement('alter table part_sales add constraint part_sales_amount_check check (
            total >= 0 and discount_value >= 0 and discount_amount >= 0 and paid_now >= 0 and paid_now <= total and (customer_id is not null or paid_now = total))');

        Schema::create('part_sale_items', function (Blueprint $table) use ($discount): void {
            $table->id();
            $table->foreignId('part_sale_id')->constrained()->restrictOnDelete();
            $table->foreignId('part_id')->index()->constrained()->restrictOnDelete();
            $table->decimal('qty', 12, 3);
            $table->decimal('unit_price', 14, 2);
            $discount($table);
            $table->decimal('bill_discount_share', 14, 2)->default(0);
            $table->decimal('line_total', 14, 2);
            $table->decimal('cost_total', 14, 2)->default(0);
            $table->unique(['part_sale_id', 'part_id']);
        });
        EnumConstraint::apply('part_sale_items', 'discount_type', DiscountType::class);
        DB::statement('alter table part_sale_items add constraint part_sale_items_amount_check check (
            qty > 0 and unit_price > 0 and discount_value >= 0 and discount_amount >= 0 and bill_discount_share >= 0 and line_total >= 0 and cost_total >= 0)');
    }

    public function down(): void
    {
        Schema::dropIfExists('part_sale_items');
        Schema::dropIfExists('part_sales');
    }
};
