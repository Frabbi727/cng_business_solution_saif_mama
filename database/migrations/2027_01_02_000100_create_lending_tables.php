<?php

use App\Enums\AccountCode;
use App\Enums\LendingInterest;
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
        foreach ([[AccountCode::MoneyLent, 'Money Lent'], [AccountCode::LendingInterest, 'Lending Interest']] as [$code, $name]) {
            DB::table('accounts')->insertOrIgnore(['code' => $code->value, 'name' => $name, 'type' => $code->type()->value, 'created_at' => now(), 'updated_at' => now()]);
        }

        EnumConstraint::apply('operations', 'type', OperationType::class);

        Schema::create('borrowers', function (Blueprint $table): void {
            $table->id();
            $table->string('name', 80)->index();
            $table->string('phone', 20)->nullable();
            $table->string('note', 300)->nullable();
            $table->timestamps();
        });

        Schema::table('journal_lines', fn (Blueprint $table) => $table->foreignId('borrower_id')->nullable()->index()->constrained()->restrictOnDelete());

        Schema::create('lendings', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('borrower_id')->index()->constrained()->restrictOnDelete();
            $table->string('description', 200)->nullable();
            $table->decimal('amount', 14, 2);
            $table->boolean('already_running')->default(false);
            $table->date('return_date')->nullable();
            $table->string('interest_type', 10);
            $table->decimal('interest_value', 14, 2)->default(0);
            $table->decimal('interest', 14, 2)->default(0);
            DocumentColumns::add($table);
        });
        EnumConstraint::apply('lendings', 'interest_type', LendingInterest::class);
        DocumentColumns::check('lendings');
        DB::statement('alter table lendings add constraint lendings_amount_check check (amount > 0 and interest_value >= 0 and interest >= 0 and (return_date is null or return_date >= date))');

        Schema::create('lending_collections', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('lending_id')->index()->constrained()->restrictOnDelete();
            $table->decimal('amount', 14, 2);
            $table->decimal('principal', 14, 2);
            $table->decimal('interest', 14, 2)->default(0);
            DocumentColumns::add($table);
        });
        DocumentColumns::check('lending_collections');
        DB::statement('alter table lending_collections add constraint lending_collections_amount_check check (amount > 0 and principal >= 0 and interest >= 0 and amount = principal + interest)');
    }

    public function down(): void
    {
        Schema::dropIfExists('lending_collections');
        Schema::dropIfExists('lendings');
        Schema::table('journal_lines', fn (Blueprint $table) => $table->dropConstrainedForeignId('borrower_id'));
        Schema::dropIfExists('borrowers');
        // The accounts stay. The books may already use them.
    }
};
