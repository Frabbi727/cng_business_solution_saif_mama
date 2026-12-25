<?php

use App\Enums\OperationType;
use App\Enums\PartAdjustmentReason;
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

        Schema::create('part_returns', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('part_sale_id')->nullable()->index()->constrained()->restrictOnDelete();
            $table->decimal('value', 14, 2);
            $table->decimal('refund', 14, 2)->default(0);
            DocumentColumns::sequence($table);
            DocumentColumns::add($table);
        });
        DocumentColumns::check('part_returns');
        // Goods sold before the app have no baki here, so all of their value is refunded.
        DB::statement('alter table part_returns add constraint part_returns_amount_check check (value >= 0 and refund >= 0 and refund <= value and (part_sale_id is not null or refund = value))');

        Schema::create('part_return_items', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('part_return_id')->constrained()->restrictOnDelete();
            $table->foreignId('part_id')->index()->constrained()->restrictOnDelete();
            $table->decimal('qty', 12, 3);
            $table->decimal('value', 14, 2);
            $table->decimal('discount', 14, 2)->default(0);
            $table->decimal('cost', 14, 2)->default(0);
            $table->boolean('back_to_stock');
            $table->unique(['part_return_id', 'part_id']);
        });
        DB::statement('alter table part_return_items add constraint part_return_items_amount_check check (qty > 0 and value >= 0 and discount >= 0 and cost >= 0)');

        Schema::create('part_adjustments', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('part_id')->index()->constrained()->restrictOnDelete();
            $table->string('reason', 10);
            $table->decimal('counted_qty', 12, 3)->nullable();
            $table->decimal('qty_change', 12, 3)->default(0);
            $table->decimal('value_change', 14, 2)->default(0);
            DocumentColumns::sequence($table);
            DocumentColumns::add($table);
        });
        EnumConstraint::apply('part_adjustments', 'reason', PartAdjustmentReason::class);
        DocumentColumns::check('part_adjustments');
        DB::statement("alter table part_adjustments add constraint part_adjustments_amount_check check (
            (reason = 'count') = (counted_qty is not null) and (counted_qty is null or counted_qty >= 0)
            and (reason <> 'damage' or qty_change < 0) and qty_change * value_change >= 0)");
    }

    public function down(): void
    {
        Schema::dropIfExists('part_adjustments');
        Schema::dropIfExists('part_return_items');
        Schema::dropIfExists('part_returns');
    }
};
