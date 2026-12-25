<?php

use App\Enums\ProductKind;
use App\Support\EnumConstraint;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * A main category has a kind. A sub-category has none, because it follows its main category.
     */
    public function up(): void
    {
        Schema::table('part_categories', fn (Blueprint $table) => $table->string('kind', 10)->nullable());
        DB::table('part_categories')->whereNull('parent_id')->update(['kind' => ProductKind::Mobil->value]);
        EnumConstraint::apply('part_categories', 'kind', ProductKind::class);
        DB::statement('alter table part_categories add constraint part_categories_kind_on_main_check check ((parent_id is null) = (kind is not null))');

        Schema::table('shop_settings', fn (Blueprint $table) => $table->boolean('sells_spare_parts')->default(false));
    }

    public function down(): void
    {
        Schema::table('shop_settings', fn (Blueprint $table) => $table->dropColumn('sells_spare_parts'));
        Schema::table('part_categories', fn (Blueprint $table) => $table->dropColumn('kind'));
    }
};
