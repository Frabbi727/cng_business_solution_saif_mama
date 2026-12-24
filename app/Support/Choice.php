<?php

namespace App\Support;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * Reads an id chosen in a form.
 */
class Choice
{
    /**
     * The id when there is such a row. Null for anything else.
     *
     * @param  Builder<covariant Model>  $query
     */
    public static function any(Builder $query, mixed $typed): ?int
    {
        $id = Typed::text($typed);

        return ctype_digit($id) && strlen($id) < 19 ? $query->whereKey((int) $id)->value('id') : null;
    }

    /**
     * The id when the row is switched on, or when the document already had it.
     *
     * @param  Builder<covariant Model>  $query
     */
    public static function active(Builder $query, mixed $typed, ?int $current = null): ?int
    {
        return self::any($query->where(fn (Builder $query) => $query->where('is_active', true)->orWhere('id', $current)), $typed);
    }
}
