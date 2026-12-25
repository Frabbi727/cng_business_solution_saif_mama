<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Such as the TrxID of a bKash payment.
     */
    public function up(): void
    {
        Schema::table('payment_lines', fn (Blueprint $table) => $table->string('note', 100)->nullable());
    }

    public function down(): void
    {
        Schema::table('payment_lines', fn (Blueprint $table) => $table->dropColumn('note'));
    }
};
