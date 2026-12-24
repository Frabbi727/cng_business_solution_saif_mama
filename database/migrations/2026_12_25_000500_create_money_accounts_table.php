<?php

use App\Enums\AccountType;
use App\Enums\MoneyAccountType;
use App\Support\EnumConstraint;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('money_accounts', function (Blueprint $table) {
            $table->id();
            $table->string('name', 80);
            $table->string('type', 10);
            $table->string('bank_name', 80)->nullable();
            $table->string('branch', 80)->nullable();
            $table->string('account_number', 40)->nullable();
            $table->foreignId('account_id')->unique()->constrained()->restrictOnDelete();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });
        EnumConstraint::apply('money_accounts', 'type', MoneyAccountType::class);
        DB::statement("alter table money_accounts add constraint money_accounts_bank_name_check check (type <> 'bank' or bank_name is not null)");
        DB::statement("create unique index money_accounts_name_unique on money_accounts (lower(btrim(regexp_replace(name, '\\s+', ' ', 'g'))))");

        $times = ['created_at' => now(), 'updated_at' => now()];
        $accountId = DB::table('accounts')->insertGetId(['code' => '1000', 'name' => 'ক্যাশ', 'type' => AccountType::Asset->value, ...$times]);
        DB::table('money_accounts')->insert(['name' => 'ক্যাশ', 'type' => MoneyAccountType::Cash->value, 'account_id' => $accountId, ...$times]);
    }

    public function down(): void
    {
        Schema::dropIfExists('money_accounts');
        DB::table('accounts')->whereBetween('code', ['1000', '1099'])->delete();
    }
};
