<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('day_closes', function (Blueprint $table) {
            $table->id();
            $table->date('date');
            $table->foreignId('closed_by')->constrained('users')->restrictOnDelete();
            $table->timestampTz('closed_at');
            $table->timestampTz('corrected_at')->nullable();
            $table->foreignId('reopened_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestampTz('reopened_at')->nullable();
            $table->timestamps();
        });
        DB::statement('create unique index day_closes_one_per_date on day_closes (date) where reopened_at is null');
        DB::statement('alter table day_closes add constraint day_closes_reopened_check check ((reopened_at is null) = (reopened_by is null))');

        Schema::create('day_close_counts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('day_close_id')->constrained()->restrictOnDelete();
            $table->foreignId('money_account_id')->index()->constrained()->restrictOnDelete();
            $table->decimal('expected', 14, 2);
            $table->decimal('counted', 14, 2);
            $table->decimal('difference', 14, 2);
            $table->unique(['day_close_id', 'money_account_id']);
        });
        DB::statement('alter table day_close_counts add constraint day_close_counts_difference_check check (counted >= 0 and difference = counted - expected)');
    }

    public function down(): void
    {
        Schema::dropIfExists('day_close_counts');
        Schema::dropIfExists('day_closes');
    }
};
