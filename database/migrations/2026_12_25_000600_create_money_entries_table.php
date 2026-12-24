<?php

use App\Enums\MoneyEntryType;
use App\Support\EnumConstraint;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('money_entries', function (Blueprint $table) {
            $table->id();
            $table->string('type', 20);
            $table->date('date')->index();
            $table->foreignId('money_account_id')->index()->constrained()->restrictOnDelete();
            $table->foreignId('to_money_account_id')->nullable()->index()->constrained('money_accounts')->restrictOnDelete();
            $table->decimal('amount', 14, 2);
            $table->decimal('fee', 14, 2)->default(0);
            $table->string('note', 300)->nullable();
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->timestampTz('cancelled_at')->nullable();
            $table->foreignId('cancelled_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->string('cancel_reason', 300)->nullable();
            $table->timestamps();
        });

        EnumConstraint::apply('money_entries', 'type', MoneyEntryType::class);
        DB::statement('alter table money_entries add constraint money_entries_amount_check check (amount > 0 and fee >= 0)');
        DB::statement("alter table money_entries add constraint money_entries_transfer_check check (
            (type = 'transfer' and to_money_account_id is not null and to_money_account_id <> money_account_id)
            or (type <> 'transfer' and to_money_account_id is null and fee = 0))");
        DB::statement('alter table money_entries add constraint money_entries_cancel_check check ((cancelled_at is null) = (cancelled_by is null) and (cancelled_at is null) = (cancel_reason is null))');
    }

    public function down(): void
    {
        Schema::dropIfExists('money_entries');
    }
};
