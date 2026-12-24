<?php

use App\Enums\SupplierPaymentType;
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
        Schema::create('supplier_payments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('supplier_id')->index()->constrained()->restrictOnDelete();
            $table->string('type', 10);
            $table->decimal('amount', 14, 2);
            DocumentColumns::add($table);
        });
        EnumConstraint::apply('supplier_payments', 'type', SupplierPaymentType::class);
        DocumentColumns::check('supplier_payments');
        DB::statement('alter table supplier_payments add constraint supplier_payments_amount_check check (amount > 0)');
    }

    public function down(): void
    {
        Schema::dropIfExists('supplier_payments');
    }
};
