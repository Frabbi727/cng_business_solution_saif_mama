<?php

use App\Enums\InterestMode;
use App\Support\EnumConstraint;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('shop_settings', function (Blueprint $table) {
            $table->unsignedSmallInteger('id')->primary();
            $table->string('name', 120);
            $table->string('address', 300)->nullable();
            $table->string('phone', 30)->nullable();
            $table->string('second_phone', 30)->nullable();
            $table->string('email', 120)->nullable();
            $table->string('bill_footer', 300)->nullable();
            $table->string('logo_path')->nullable();
            $table->boolean('show_logo')->default(true);
            $table->decimal('interest_rate', 5, 2)->nullable();
            $table->string('interest_mode', 20);
            $table->boolean('parts_credit_allowed')->default(true);
            $table->timestamps();
        });

        EnumConstraint::apply('shop_settings', 'interest_mode', InterestMode::class);
        DB::statement('alter table shop_settings add constraint shop_settings_single_row check (id = 1)');
        DB::statement('alter table shop_settings add constraint shop_settings_interest_rate_check check (interest_rate between 0 and 100)');

        DB::table('shop_settings')->insert([
            'id' => 1,
            'name' => 'CNG ও পার্টস',
            'interest_mode' => InterestMode::PerYear->value,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    public function down(): void
    {
        Schema::dropIfExists('shop_settings');
    }
};
