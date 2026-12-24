<?php

namespace App\Support;

use Illuminate\Database\Eloquent\Model;

/**
 * Numbers such as P-00001. Documents are never erased, so a number is never used again.
 */
class DocumentNumber
{
    /**
     * Call it inside an operation, which lets only one user write at a time.
     *
     * @param  class-string<Model>  $model
     */
    public static function next(string $model, string $column, string $prefix): string
    {
        $last = (int) $model::query()->selectRaw("max(substring({$column} from '[0-9]+$')::bigint) as last")->value('last');

        return sprintf('%s-%05d', $prefix, $last + 1);
    }
}
