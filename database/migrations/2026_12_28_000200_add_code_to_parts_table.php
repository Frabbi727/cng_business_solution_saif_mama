<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * The barcode or a short code of the shop, for selling without a search.
     */
    public function up(): void
    {
        Schema::table('parts', fn (Blueprint $table) => $table->string('code', 40)->nullable());
        DB::statement('create unique index parts_code_unique on parts (lower(code))');
    }

    public function down(): void
    {
        Schema::table('parts', fn (Blueprint $table) => $table->dropColumn('code'));
    }
};
