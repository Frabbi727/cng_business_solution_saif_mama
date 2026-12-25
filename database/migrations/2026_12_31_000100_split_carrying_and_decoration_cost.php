<?php

use App\Enums\UnitCostType;
use App\Support\EnumConstraint;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('cng_units', function (Blueprint $table) {
            $table->renameColumn('extra_share', 'carrying_cost');
        });
        Schema::table('cng_units', function (Blueprint $table) {
            $table->decimal('decoration_cost', 14, 2)->default(0);
        });
        DB::statement('alter table cng_units add constraint cng_units_decoration_cost_check check (decoration_cost >= 0)');

        // What a cost was for is not known before this, so every earlier one is "other".
        Schema::table('cng_unit_costs', function (Blueprint $table) {
            $table->string('type', 20)->default(UnitCostType::Other->value);
            $table->string('name', 80)->nullable()->change();
        });
        DB::statement('alter table cng_unit_costs alter column type drop default');
        EnumConstraint::apply('cng_unit_costs', 'type', UnitCostType::class);
        DB::statement("alter table cng_unit_costs add constraint cng_unit_costs_name_check check (type <> 'other' or name is not null)");
    }

    /**
     * Decoration goes back into the one shared column, so every total stays right.
     */
    public function down(): void
    {
        DB::statement('alter table cng_unit_costs drop constraint cng_unit_costs_name_check');
        DB::table('cng_unit_costs')->whereNull('name')->update(['name' => DB::raw('initcap(type)')]);
        Schema::table('cng_unit_costs', function (Blueprint $table) {
            $table->dropColumn('type');
            $table->string('name', 80)->nullable(false)->change();
        });

        DB::table('cng_units')->update(['carrying_cost' => DB::raw('carrying_cost + decoration_cost')]);
        Schema::table('cng_units', function (Blueprint $table) {
            $table->dropColumn('decoration_cost');
        });
        Schema::table('cng_units', function (Blueprint $table) {
            $table->renameColumn('carrying_cost', 'extra_share');
        });
    }
};
