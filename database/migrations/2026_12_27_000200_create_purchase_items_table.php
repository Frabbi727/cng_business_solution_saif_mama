<?php

use App\Support\DocumentColumns;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('purchases', fn (Blueprint $table) => DocumentColumns::sequence($table));

        Schema::create('purchase_items', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('purchase_id')->constrained()->restrictOnDelete();
            $table->foreignId('part_id')->index()->constrained()->restrictOnDelete();
            $table->decimal('qty', 12, 3);
            $table->decimal('line_total', 14, 2);
            $table->decimal('extra_share', 14, 2)->default(0);
            $table->unique(['purchase_id', 'part_id']);
        });
        DB::statement('alter table purchase_items add constraint purchase_items_amount_check check (qty > 0 and line_total > 0 and extra_share >= 0)');
    }

    public function down(): void
    {
        Schema::dropIfExists('purchase_items');
        Schema::table('purchases', fn (Blueprint $table) => $table->dropColumn('sequence'));
    }
};
