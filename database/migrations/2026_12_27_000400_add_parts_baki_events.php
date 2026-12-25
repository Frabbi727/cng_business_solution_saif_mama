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

        // Money from a customer is for one contract or for one parts bill.
        Schema::table('customer_payments', function (Blueprint $table): void {
            $table->unsignedBigInteger('contract_id')->nullable()->change();
            $table->foreignId('part_sale_id')->nullable()->index()->constrained()->restrictOnDelete();
        });
        DB::statement('alter table customer_payments add constraint customer_payments_bill_check check (
            num_nonnulls(contract_id, part_sale_id) = 1 and (part_sale_id is null or (interest_part = 0 and settlement_id is null)))');

        Schema::create('part_sale_waivers', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('part_sale_id')->index()->constrained()->restrictOnDelete();
            $table->decimal('amount', 14, 2);
            DocumentColumns::sequence($table);
            DocumentColumns::add($table);
        });
        DocumentColumns::check('part_sale_waivers');
        DB::statement('alter table part_sale_waivers add constraint part_sale_waivers_amount_check check (amount > 0)');
    }

    /**
     * Not possible while money was received for a parts bill, because it would have to be erased.
     */
    public function down(): void
    {
        Schema::dropIfExists('part_sale_waivers');
        DB::statement('alter table customer_payments drop constraint customer_payments_bill_check');
        Schema::table('customer_payments', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('part_sale_id');
            $table->unsignedBigInteger('contract_id')->nullable(false)->change();
        });
    }
};
