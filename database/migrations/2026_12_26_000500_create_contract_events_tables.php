<?php

use App\Enums\AdjustmentType;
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
        $common = function (Blueprint $table): void {
            $table->foreignId('contract_id')->index()->constrained()->restrictOnDelete();
            DocumentColumns::sequence($table);
            DocumentColumns::add($table);
        };

        Schema::create('customer_payments', function (Blueprint $table) use ($common) {
            $table->id();
            $table->string('receipt_no', 20)->unique();
            $table->foreignId('operation_id')->index()->constrained()->restrictOnDelete();
            $table->decimal('amount', 14, 2);
            $table->decimal('interest_part', 14, 2)->default(0);
            $table->uuid('settlement_id')->nullable()->index();
            $common($table);
        });
        DocumentColumns::check('customer_payments');
        DB::statement('alter table customer_payments add constraint customer_payments_amount_check check (amount > 0 and interest_part >= 0 and interest_part <= amount)');

        Schema::create('contract_adjustments', function (Blueprint $table) use ($common) {
            $table->id();
            $table->string('type', 10);
            $table->decimal('amount', 14, 2);
            $table->decimal('interest_part', 14, 2)->default(0);
            $table->decimal('loss_part', 14, 2)->default(0);
            $table->date('due_date')->nullable();
            $table->uuid('settlement_id')->nullable()->index();
            $common($table);
        });
        EnumConstraint::apply('contract_adjustments', 'type', AdjustmentType::class);
        DocumentColumns::check('contract_adjustments');
        // A settlement can end up without maf when an older payment is corrected.
        DB::statement("alter table contract_adjustments add constraint contract_adjustments_amount_check check (
            amount >= 0 and (amount > 0 or settlement_id is not null) and interest_part >= 0 and loss_part >= 0
            and ((type = 'waiver' and due_date is null) or (type = 'charge' and due_date is not null and settlement_id is null and interest_part = 0 and loss_part = 0)))");

        Schema::create('contract_reschedules', function (Blueprint $table) use ($common) {
            $table->id();
            $table->unsignedSmallInteger('months');
            $table->date('first_due_date');
            $table->jsonb('dates');
            $common($table);
        });
        DocumentColumns::check('contract_reschedules');
        DB::statement('alter table contract_reschedules add constraint contract_reschedules_months_check check (months between 1 and 120)');

        Schema::create('contract_returns', function (Blueprint $table) use ($common) {
            $table->id();
            $table->decimal('agreed_value', 14, 2);
            $table->decimal('refund', 14, 2)->default(0);
            $table->decimal('due_before', 14, 2)->default(0);
            $table->decimal('interest_before', 14, 2)->default(0);
            $common($table);
        });
        DocumentColumns::check('contract_returns');
        DB::statement('alter table contract_returns add constraint contract_returns_amount_check check (agreed_value > 0 and refund >= 0 and due_before >= 0 and interest_before >= 0)');
        DB::statement('create unique index contract_returns_contract_id_unique on contract_returns (contract_id) where cancelled_at is null');
    }

    public function down(): void
    {
        Schema::dropIfExists('contract_returns');
        Schema::dropIfExists('contract_reschedules');
        Schema::dropIfExists('contract_adjustments');
        Schema::dropIfExists('customer_payments');
    }
};
