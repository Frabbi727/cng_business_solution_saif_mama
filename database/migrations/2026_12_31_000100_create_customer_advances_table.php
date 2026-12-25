<?php

use App\Enums\AccountCode;
use App\Enums\CustomerAdvanceType;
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
        // A new shop already got this account when the ledger was made.
        DB::table('accounts')->insertOrIgnore([
            'code' => AccountCode::CustomerAdvance->value, 'name' => 'Customer Advance', 'type' => AccountCode::CustomerAdvance->type()->value, 'created_at' => now(), 'updated_at' => now(),
        ]);
        EnumConstraint::apply('operations', 'type', OperationType::class);

        Schema::create('customer_advances', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('customer_id')->index()->constrained()->restrictOnDelete();
            $table->string('type', 20);
            $table->decimal('amount', 14, 2);
            DocumentColumns::add($table);
        });
        EnumConstraint::apply('customer_advances', 'type', CustomerAdvanceType::class);
        DocumentColumns::check('customer_advances');
        DB::statement('alter table customer_advances add constraint customer_advances_amount_check check (amount > 0)');

        Schema::table('part_sales', function (Blueprint $table): void {
            $table->decimal('advance_used', 14, 2)->default(0);
            $table->decimal('advance_kept', 14, 2)->default(0);
        });
        DB::statement('alter table part_sales add constraint part_sales_advance_check check (
            advance_used >= 0 and advance_kept >= 0 and paid_now + advance_used <= total
            and (customer_id is not null or advance_used + advance_kept = 0)
            and (advance_kept = 0 or (advance_used = 0 and paid_now = total)))');
    }

    public function down(): void
    {
        DB::statement('alter table part_sales drop constraint part_sales_advance_check');
        Schema::table('part_sales', fn (Blueprint $table) => $table->dropColumn(['advance_used', 'advance_kept']));
        Schema::dropIfExists('customer_advances');
        // The account stays. The books may already use it.
    }
};
