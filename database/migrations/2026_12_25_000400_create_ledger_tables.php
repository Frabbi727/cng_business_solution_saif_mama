<?php

use App\Enums\AccountCode;
use App\Enums\AccountType;
use App\Enums\Division;
use App\Enums\OperationType;
use App\Support\EnumConstraint;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const BANK_CHARGE = 'ব্যাংক চার্জ';

    public function up(): void
    {
        Schema::create('accounts', function (Blueprint $table) {
            $table->id();
            $table->string('code', 10)->unique();
            $table->string('name', 80);
            $table->string('type', 20);
            $table->timestamps();
        });
        EnumConstraint::apply('accounts', 'type', AccountType::class);

        foreach (AccountCode::cases() as $code) {
            $this->addAccount($code->value, preg_replace('/(?<!^)[A-Z]/', ' $0', $code->name), $code->type());
        }

        $this->giveCategoriesAccounts();

        Schema::create('operations', function (Blueprint $table) {
            $table->id();
            $table->uuid('request_id')->unique();
            $table->string('type', 30);
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->nullableMorphs('subject');
            $table->timestampTz('created_at');
        });
        EnumConstraint::apply('operations', 'type', OperationType::class);
        Schema::table('activity_logs', fn (Blueprint $table) => $table->foreign('operation_id')->references('id')->on('operations')->restrictOnDelete());

        Schema::create('journal_entries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('operation_id')->index()->constrained()->restrictOnDelete();
            $table->date('date')->index();
            $table->string('event', 40);
            $table->morphs('source');
            $table->foreignId('reverses_id')->nullable()->unique()->constrained('journal_entries')->restrictOnDelete();
            $table->timestampTz('created_at');
        });

        Schema::create('journal_lines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('journal_entry_id')->index()->constrained()->restrictOnDelete();
            $table->foreignId('account_id')->constrained()->restrictOnDelete();
            $table->decimal('debit', 14, 2)->default(0);
            $table->decimal('credit', 14, 2)->default(0);
            $table->string('division', 10);
            $table->index(['account_id', 'journal_entry_id']);
        });
        EnumConstraint::apply('journal_lines', 'division', Division::class);
        DB::statement('alter table journal_lines add constraint journal_lines_one_side_check check ((debit > 0 and credit = 0) or (credit > 0 and debit = 0))');

        DB::unprepared(<<<'SQL'
            create or replace function check_journal_entry() returns trigger language plpgsql as $$
            declare
                entry_id bigint;
                line_count bigint;
                difference numeric;
            begin
                if tg_table_name = 'journal_entries' then
                    entry_id := new.id;
                else
                    entry_id := new.journal_entry_id;
                end if;

                select count(*), coalesce(sum(debit - credit), 0) into line_count, difference
                from journal_lines where journal_entry_id = entry_id;

                if line_count = 0 then
                    raise exception 'Journal entry % has no lines', entry_id;
                end if;
                if difference <> 0 then
                    raise exception 'Journal entry % is not balanced', entry_id;
                end if;

                return null;
            end;
            $$;

            create constraint trigger journal_entries_complete after insert on journal_entries
                deferrable initially deferred for each row execute function check_journal_entry();
            create constraint trigger journal_lines_balanced after insert on journal_lines
                deferrable initially deferred for each row execute function check_journal_entry();

            create or replace function refuse_journal_change() returns trigger language plpgsql as $$
            begin
                raise exception '% is append-only', tg_table_name;
            end;
            $$;

            create trigger journal_entries_append_only before update or delete or truncate on journal_entries
                for each statement execute function refuse_journal_change();
            create trigger journal_lines_append_only before update or delete or truncate on journal_lines
                for each statement execute function refuse_journal_change();
        SQL);
    }

    public function down(): void
    {
        Schema::dropIfExists('journal_lines');
        Schema::dropIfExists('journal_entries');
        DB::statement('drop function if exists check_journal_entry()');
        DB::statement('drop function if exists refuse_journal_change()');
        Schema::table('activity_logs', fn (Blueprint $table) => $table->dropForeign(['operation_id']));
        Schema::dropIfExists('operations');
        Schema::table('expense_categories', fn (Blueprint $table) => $table->dropConstrainedForeignId('account_id'));
        Schema::table('expense_categories', fn (Blueprint $table) => $table->dropColumn('is_system'));
        Schema::dropIfExists('accounts');
    }

    /**
     * Every expense category gets its own account. Bank charge comes first and is always there.
     */
    private function giveCategoriesAccounts(): void
    {
        Schema::table('expense_categories', function (Blueprint $table) {
            $table->foreignId('account_id')->nullable()->unique()->constrained()->restrictOnDelete();
            $table->boolean('is_system')->default(false);
        });

        DB::table('expense_categories')->insertOrIgnore([
            'name' => self::BANK_CHARGE, 'is_active' => true, 'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('expense_categories')->where('name', self::BANK_CHARGE)->update(['is_system' => true, 'is_active' => true]);

        $code = 6000;

        foreach (DB::table('expense_categories')->orderByDesc('is_system')->orderBy('id')->get() as $category) {
            $accountId = $this->addAccount((string) $code++, $category->name, AccountType::Expense);
            DB::table('expense_categories')->where('id', $category->id)->update(['account_id' => $accountId]);
        }

        Schema::table('expense_categories', fn (Blueprint $table) => $table->unsignedBigInteger('account_id')->nullable(false)->change());
        DB::statement('create unique index expense_categories_one_system on expense_categories (is_system) where is_system');
    }

    private function addAccount(string $code, string $name, AccountType $type): int
    {
        return DB::table('accounts')->insertGetId([
            'code' => $code, 'name' => $name, 'type' => $type->value, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }
};
