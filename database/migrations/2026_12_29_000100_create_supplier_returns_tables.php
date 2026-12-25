<?php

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

        Schema::create('supplier_returns', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('supplier_id')->index()->constrained()->restrictOnDelete();
            $table->decimal('value', 14, 2);
            $table->decimal('refund', 14, 2)->default(0);
            DocumentColumns::sequence($table);
            DocumentColumns::add($table);
        });
        DocumentColumns::check('supplier_returns');
        DB::statement('alter table supplier_returns add constraint supplier_returns_amount_check check (value > 0 and refund >= 0 and refund <= value)');

        Schema::create('supplier_return_items', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('supplier_return_id')->constrained()->restrictOnDelete();
            $table->foreignId('part_id')->index()->constrained()->restrictOnDelete();
            $table->decimal('qty', 12, 3);
            $table->decimal('value', 14, 2);
            $table->decimal('cost', 14, 2)->default(0);
            $table->unique(['supplier_return_id', 'part_id']);
        });
        DB::statement('alter table supplier_return_items add constraint supplier_return_items_amount_check check (qty > 0 and value > 0 and cost >= 0)');
    }

    public function down(): void
    {
        Schema::dropIfExists('supplier_return_items');
        Schema::dropIfExists('supplier_returns');
    }
};
