<?php

namespace App\Support;

use BackedEnum;
use Illuminate\Support\Facades\DB;

/**
 * Keeps a database column limited to the values of a PHP enum.
 */
class EnumConstraint
{
    /**
     * Add the check constraint, replacing an earlier version of it.
     *
     * @param  class-string<BackedEnum>  $enum
     */
    public static function apply(string $table, string $column, string $enum): void
    {
        $name = "{$table}_{$column}_check";
        $values = implode(', ', array_map(
            fn (BackedEnum $case): string => DB::getPdo()->quote((string) $case->value),
            $enum::cases(),
        ));

        DB::statement("alter table {$table} drop constraint if exists {$name}");
        DB::statement("alter table {$table} add constraint {$name} check ({$column} in ({$values}))");
    }
}
