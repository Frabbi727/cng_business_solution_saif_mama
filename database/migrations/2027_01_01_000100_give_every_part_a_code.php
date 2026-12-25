<?php

use App\Models\Part;
use Illuminate\Database\Migrations\Migration;

return new class extends Migration
{
    /**
     * Products saved before codes were given by themselves get one too. Typed codes stay.
     */
    public function up(): void
    {
        Part::query()->whereNull('code')->orderBy('id')->each(fn (Part $part) => $part->update(['code' => $part->freeCode()]));
    }

    /**
     * The codes may be in use by now, so they stay.
     */
    public function down(): void {}
};
