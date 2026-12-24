<?php

use App\Enums\ContractStatus;
use App\Enums\DiscountType;
use App\Enums\InterestMode;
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
        Schema::create('contracts', function (Blueprint $table) {
            $table->id();
            $table->string('contract_no', 20)->unique();
            $table->foreignId('customer_id')->index()->constrained()->restrictOnDelete();
            $table->foreignId('cng_unit_id')->index()->constrained()->restrictOnDelete();
            $table->decimal('sale_price', 14, 2);
            $table->string('discount_type', 10)->nullable();
            $table->decimal('discount_value', 14, 2)->default(0);
            $table->decimal('discount_amount', 14, 2)->default(0);
            $table->decimal('unit_cost', 14, 2);
            $table->decimal('down_payment', 14, 2);
            $table->decimal('principal', 14, 2);
            $table->decimal('interest_rate', 5, 2);
            $table->string('interest_mode', 20);
            $table->decimal('interest_total', 14, 2);
            $table->unsignedSmallInteger('tenure_months');
            $table->date('first_due_date')->nullable();
            $table->decimal('schedule_base', 14, 2)->default(0);
            $table->string('status', 10)->index();
            $table->date('closed_at')->nullable();
            DocumentColumns::sequence($table);
            DocumentColumns::add($table);
        });
        EnumConstraint::apply('contracts', 'discount_type', DiscountType::class);
        EnumConstraint::apply('contracts', 'interest_mode', InterestMode::class);
        EnumConstraint::apply('contracts', 'status', ContractStatus::class);
        DocumentColumns::check('contracts');
        DB::statement("create unique index contracts_cng_unit_id_unique on contracts (cng_unit_id) where status in ('active', 'closed')");
        DB::statement('alter table contracts add constraint contracts_amount_check check (
            sale_price > 0 and discount_value >= 0 and discount_amount >= 0 and unit_cost >= 0 and down_payment >= 0 and principal >= 0 and interest_total >= 0
            and sale_price = discount_amount + down_payment + principal and (principal > 0 or (interest_total = 0 and tenure_months = 0)))');
        DB::statement('alter table contracts add constraint contracts_tenure_check check ((tenure_months between 1 and 120 and first_due_date is not null) or (tenure_months = 0 and first_due_date is null))');

        Schema::create('contract_installments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('contract_id')->constrained()->restrictOnDelete();
            $table->unsignedSmallInteger('number');
            $table->date('due_date')->index();
            $table->decimal('amount', 14, 2);
            $table->unique(['contract_id', 'number']);
        });
        DB::statement('alter table contract_installments add constraint contract_installments_amount_check check (amount > 0)');
    }

    public function down(): void
    {
        Schema::dropIfExists('contract_installments');
        Schema::dropIfExists('contracts');
    }
};
