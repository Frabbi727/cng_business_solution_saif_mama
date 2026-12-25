<?php

use App\Enums\AccountCode;
use App\Support\BanglaText;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $times = ['created_at' => now(), 'updated_at' => now()];

        // A new shop already got this account when the ledger was made.
        DB::table('accounts')->insertOrIgnore(['code' => AccountCode::ExtraCharges->value, 'name' => 'Extra Charges', 'type' => AccountCode::ExtraCharges->type()->value, ...$times]);

        Schema::create('charge_types', function (Blueprint $table): void {
            $table->id();
            $table->string('name', 80);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });
        DB::statement('create unique index charge_types_name_unique on charge_types (lower(name))');

        foreach (['লেবার চার্জ', 'বহন খরচ'] as $name) {
            DB::table('charge_types')->insert(['name' => BanglaText::normalize($name), ...$times]);
        }

        Schema::create('part_sale_charges', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('part_sale_id')->constrained()->restrictOnDelete();
            $table->foreignId('charge_type_id')->index()->constrained()->restrictOnDelete();
            $table->decimal('amount', 14, 2);
            $table->unique(['part_sale_id', 'charge_type_id']);
        });
        DB::statement('alter table part_sale_charges add constraint part_sale_charges_amount_check check (amount > 0)');
    }

    public function down(): void
    {
        Schema::dropIfExists('part_sale_charges');
        Schema::dropIfExists('charge_types');
        // The account stays. The books may already use it.
    }
};
