<?php

use App\Enums\LoanEntryType;
use App\Support\EnumConstraint;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        EnumConstraint::apply('loan_entries', 'type', LoanEntryType::class);
        DB::statement("alter table loan_entries add constraint loan_entries_waived_check check (type <> 'waived' or interest = 0)");

        Schema::table('lending_collections', function (Blueprint $table): void {
            $table->boolean('is_waived')->default(false);
        });
        DB::statement('alter table lending_collections add constraint lending_collections_waived_check check (not is_waived or interest = 0)');
    }

    /**
     * Without these columns a waived amount would look like money that moved, so it is refused while there are any.
     */
    public function down(): void
    {
        if (DB::table('lending_collections')->where('is_waived', true)->exists() || DB::table('loan_entries')->where('type', 'waived')->exists()) {
            throw new RuntimeException('Some loans or lendings have waived amounts. They cannot be kept without this migration.');
        }

        DB::statement('alter table lending_collections drop constraint lending_collections_waived_check');
        Schema::table('lending_collections', function (Blueprint $table): void {
            $table->dropColumn('is_waived');
        });

        DB::statement('alter table loan_entries drop constraint loan_entries_waived_check');
    }
};
