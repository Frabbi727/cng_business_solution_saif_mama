<?php

use App\Enums\LogAction;
use App\Support\EnumConstraint;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('activity_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained()->restrictOnDelete();
            $table->string('action', 40);
            $table->nullableMorphs('subject');
            $table->string('summary_key');
            $table->jsonb('summary_data')->default('{}');
            $table->jsonb('old_values')->default('{}');
            $table->jsonb('new_values')->default('{}');
            $table->text('reason')->nullable();
            $table->string('ip_address', 45)->nullable();
            $table->text('user_agent')->nullable();
            $table->unsignedBigInteger('operation_id')->nullable()->index();
            $table->timestampTz('created_at');

            $table->index(['created_at', 'id']);
            $table->index(['user_id', 'created_at']);
        });

        EnumConstraint::apply('activity_logs', 'action', LogAction::class);

        DB::unprepared(<<<'SQL'
            create or replace function refuse_activity_log_change() returns trigger language plpgsql as $$
            begin
                raise exception 'activity_logs is append-only';
            end;
            $$;

            create trigger activity_logs_append_only
                before update or delete or truncate on activity_logs
                for each statement execute function refuse_activity_log_change();
        SQL);
    }

    public function down(): void
    {
        Schema::dropIfExists('activity_logs');
        DB::statement('drop function if exists refuse_activity_log_change()');
    }
};
