<?php

use App\Enums\Division;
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

        Schema::create('staff', function (Blueprint $table): void {
            $table->id();
            $table->string('name', 80);
            $table->string('phone', 11)->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::table('journal_lines', function (Blueprint $table): void {
            $table->foreignId('staff_id')->nullable()->index()->constrained('staff')->restrictOnDelete();
        });

        Schema::create('staff_advances', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('staff_id')->index()->constrained('staff')->restrictOnDelete();
            $table->decimal('amount', 14, 2);
            DocumentColumns::add($table);
        });
        DocumentColumns::check('staff_advances');
        DB::statement('alter table staff_advances add constraint staff_advances_amount_check check (amount > 0)');

        Schema::create('recurring_expenses', function (Blueprint $table): void {
            $table->id();
            $table->string('name', 80);
            $table->foreignId('expense_category_id')->constrained()->restrictOnDelete();
            $table->string('division', 10);
            $table->decimal('amount', 14, 2);
            $table->foreignId('staff_id')->nullable()->constrained('staff')->restrictOnDelete();
            $table->unsignedSmallInteger('day_of_month');
            $table->date('starts_on');
            $table->date('ends_on')->nullable();
            $table->timestamps();
        });
        EnumConstraint::apply('recurring_expenses', 'division', Division::class);
        DB::statement('alter table recurring_expenses add constraint recurring_expenses_values_check check (
            amount > 0 and day_of_month between 1 and 31 and extract(day from starts_on) = 1 and (ends_on is null or (extract(day from ends_on) = 1 and ends_on >= starts_on)))');

        Schema::create('expenses', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('expense_category_id')->index()->constrained()->restrictOnDelete();
            $table->string('division', 10);
            $table->date('period')->index();
            $table->decimal('amount', 14, 2);
            $table->foreignId('staff_id')->nullable()->index()->constrained('staff')->restrictOnDelete();
            $table->decimal('advance_used', 14, 2)->default(0);
            $table->foreignId('recurring_expense_id')->nullable()->constrained()->restrictOnDelete();
            DocumentColumns::add($table);
        });
        EnumConstraint::apply('expenses', 'division', Division::class);
        DocumentColumns::check('expenses');
        DB::statement("alter table expenses add constraint expenses_values_check check (
            amount > 0 and advance_used >= 0 and advance_used <= amount and (advance_used = 0 or staff_id is not null)
            and extract(day from period) = 1 and date >= period and date < period + interval '1 month')");
        DB::statement('create unique index expenses_recurring_period_unique on expenses (recurring_expense_id, period) where cancelled_at is null');

        Schema::create('expense_payments', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('expense_id')->index()->constrained()->restrictOnDelete();
            $table->decimal('amount', 14, 2);
            DocumentColumns::add($table);
        });
        DocumentColumns::check('expense_payments');
        DB::statement('alter table expense_payments add constraint expense_payments_amount_check check (amount > 0)');
    }

    public function down(): void
    {
        Schema::dropIfExists('expense_payments');
        Schema::dropIfExists('expenses');
        Schema::dropIfExists('recurring_expenses');
        Schema::dropIfExists('staff_advances');
        Schema::table('journal_lines', fn (Blueprint $table) => $table->dropConstrainedForeignId('staff_id'));
        Schema::dropIfExists('staff');
    }
};
