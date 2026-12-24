<?php

use App\Enums\Division;
use App\Enums\OperationType;
use App\Enums\PaymentPurpose;
use App\Enums\UnitStatus;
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
        DB::statement('create sequence if not exists document_sequence');

        Schema::create('purchases', function (Blueprint $table) {
            $table->id();
            $table->string('purchase_no', 20)->unique();
            $table->foreignId('supplier_id')->index()->constrained()->restrictOnDelete();
            $table->string('division', 10);
            $table->string('invoice_no', 60)->nullable();
            $table->decimal('goods_total', 14, 2);
            $table->decimal('extra_cost', 14, 2)->default(0);
            DocumentColumns::add($table);
        });
        EnumConstraint::apply('purchases', 'division', Division::class);
        DocumentColumns::check('purchases');
        DB::statement('alter table purchases add constraint purchases_amount_check check (goods_total > 0 and extra_cost >= 0)');

        Schema::create('cng_units', function (Blueprint $table) {
            $table->id();
            $table->foreignId('purchase_id')->nullable()->index()->constrained()->restrictOnDelete();
            $table->foreignId('brand_id')->index()->constrained()->restrictOnDelete();
            $table->foreignId('model_id')->index()->constrained('cng_models')->restrictOnDelete();
            $table->foreignId('color_id')->nullable()->index()->constrained('cng_colors')->restrictOnDelete();
            $table->string('chassis_no', 40);
            $table->string('chassis_key', 40);
            $table->string('engine_no', 40);
            $table->string('engine_key', 40);
            $table->decimal('purchase_price', 14, 2);
            $table->decimal('extra_share', 14, 2)->default(0);
            $table->decimal('total_cost', 14, 2);
            $table->string('status', 10)->index();
            $table->timestamps();
        });
        EnumConstraint::apply('cng_units', 'status', UnitStatus::class);
        DB::statement("create unique index cng_units_chassis_key_unique on cng_units (chassis_key) where status <> 'cancelled'");
        DB::statement("create unique index cng_units_engine_key_unique on cng_units (engine_key) where status <> 'cancelled'");
        DB::statement('alter table cng_units add constraint cng_units_amount_check check (purchase_price > 0 and extra_share >= 0 and total_cost >= 0)');

        Schema::create('cng_unit_costs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('cng_unit_id')->index()->constrained()->restrictOnDelete();
            $table->string('name', 80);
            $table->decimal('amount', 14, 2);
            DocumentColumns::sequence($table);
            DocumentColumns::add($table);
        });
        DocumentColumns::check('cng_unit_costs');
        DB::statement('alter table cng_unit_costs add constraint cng_unit_costs_amount_check check (amount > 0)');

        Schema::create('payment_lines', function (Blueprint $table) {
            $table->id();
            $table->string('source_type', 40);
            $table->unsignedBigInteger('source_id');
            $table->string('purpose', 20);
            $table->foreignId('money_account_id')->index()->constrained()->restrictOnDelete();
            $table->decimal('amount', 14, 2);
            $table->unique(['source_type', 'source_id', 'purpose', 'money_account_id']);
        });
        EnumConstraint::apply('payment_lines', 'purpose', PaymentPurpose::class);
        DB::statement('alter table payment_lines add constraint payment_lines_amount_check check (amount > 0)');
    }

    public function down(): void
    {
        Schema::dropIfExists('payment_lines');
        Schema::dropIfExists('cng_unit_costs');
        Schema::dropIfExists('cng_units');
        Schema::dropIfExists('purchases');
        DB::statement('drop sequence if exists document_sequence');
    }
};
