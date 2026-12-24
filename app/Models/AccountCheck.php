<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * One run of the check that all accounts match.
 */
class AccountCheck extends Model
{
    public const UPDATED_AT = null;

    protected $guarded = ['id'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['passed' => 'boolean', 'problems' => 'array', 'created_at' => 'immutable_datetime'];
    }

    /**
     * The problems in the reader's language.
     *
     * @return list<string>
     */
    public function sentences(): array
    {
        return array_map(fn (array $problem): string => __($problem['key'], array_map(
            fn (string $value): string => str_starts_with($value, 'trans:') ? __(substr($value, 6)) : $value,
            $problem['data'],
        )), $this->problems);
    }
}
