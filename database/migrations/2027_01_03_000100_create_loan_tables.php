<?php

use App\Enums\AccountCode;
use App\Enums\LoanEntryType;
use App\Enums\LoanKind;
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
        // A new shop already got these accounts when the ledger was made.
        foreach ([[AccountCode::LoansTaken, 'Loans Taken'], [AccountCode::LoanInterest, 'Loan Interest']] as [$code, $name]) {
            DB::table('accounts')->insertOrIgnore(['code' => $code->value, 'name' => $name, 'type' => $code->type()->value, 'created_at' => now(), 'updated_at' => now()]);
        }

        EnumConstraint::apply('operations', 'type', OperationType::class);

        Schema::create('loans', function (Blueprint $table): void {
            $table->id();
            $table->string('name', 80);
            $table->string('lender', 80);
            $table->string('kind', 10);
            $table->date('date');
            $table->decimal('approved_amount', 14, 2)->nullable();
            $table->decimal('interest_rate', 5, 2)->nullable();
            $table->string('reference', 60)->nullable();
            $table->date('end_date')->nullable();
            $table->string('note', 300)->nullable();
            $table->timestampTz('closed_at')->nullable();
            $table->timestampTz('deleted_at')->nullable();
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->timestamps();
        });
        EnumConstraint::apply('loans', 'kind', LoanKind::class);
        DB::statement("alter table loans add constraint loans_cc_check check (kind = 'cc' or (end_date is null and closed_at is null))");

        Schema::table('journal_lines', fn (Blueprint $table) => $table->foreignId('loan_id')->nullable()->index()->constrained()->restrictOnDelete());

        Schema::create('loan_plans', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('loan_id')->index()->constrained()->restrictOnDelete();
            $table->date('starts_on');
            $table->decimal('principal', 14, 2);
            $table->decimal('interest_rate', 5, 2)->nullable();
            $table->smallInteger('installments');
            $table->decimal('installment_amount', 14, 2)->nullable();
            $table->smallInteger('every_months');
            $table->date('first_due_date');
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->timestamps();
        });
        DB::statement('alter table loan_plans add constraint loan_plans_check check (principal > 0 and installments > 0 and every_months in (1, 3, 6, 12) and first_due_date >= starts_on and (installment_amount > 0 or (installment_amount is null and installments = 1)))');

        Schema::create('loan_entries', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('loan_id')->index()->constrained()->restrictOnDelete();
            $table->string('type', 10);
            $table->decimal('amount', 14, 2);
            $table->decimal('principal', 14, 2);
            $table->decimal('interest', 14, 2)->default(0);
            DocumentColumns::add($table);
        });
        EnumConstraint::apply('loan_entries', 'type', LoanEntryType::class);
        DocumentColumns::check('loan_entries');
        DB::statement("alter table loan_entries add constraint loan_entries_amount_check check (amount > 0 and principal >= 0 and interest >= 0 and amount = principal + interest and (type not in ('taken', 'owed') or interest = 0) and (type <> 'interest' or principal = 0))");
    }

    public function down(): void
    {
        Schema::dropIfExists('loan_entries');
        Schema::dropIfExists('loan_plans');
        Schema::table('journal_lines', fn (Blueprint $table) => $table->dropConstrainedForeignId('loan_id'));
        Schema::dropIfExists('loans');
        // The accounts stay. The books may already use them.
    }
};
