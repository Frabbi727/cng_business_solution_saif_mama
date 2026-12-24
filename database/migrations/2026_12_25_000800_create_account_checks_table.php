<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('account_checks', function (Blueprint $table) {
            $table->id();
            $table->timestampTz('created_at')->index();
            $table->boolean('passed');
            $table->jsonb('problems');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('account_checks');
    }
};
