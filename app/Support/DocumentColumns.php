<?php

namespace App\Support;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;

/**
 * The columns every document has: date, note, who wrote it, and who deleted it and why.
 */
class DocumentColumns
{
    public static function add(Blueprint $table): void
    {
        $table->date('date')->index();
        $table->string('note', 300)->nullable();
        $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
        $table->timestampTz('cancelled_at')->nullable();
        $table->foreignId('cancelled_by')->nullable()->constrained('users')->restrictOnDelete();
        $table->string('cancel_reason', 300)->nullable();
        $table->timestamps();
    }

    /**
     * The place of a document among the others of the same CNG or contract. A correction never changes it.
     */
    public static function sequence(Blueprint $table): void
    {
        $table->bigInteger('sequence')->default(DB::raw("nextval('document_sequence')"))->unique();
    }

    /**
     * A deleted document always says who deleted it and why.
     */
    public static function check(string $table): void
    {
        DB::statement("alter table {$table} add constraint {$table}_cancel_check check ((cancelled_at is null) = (cancelled_by is null) and (cancelled_at is null) = (cancel_reason is null))");
    }
}
