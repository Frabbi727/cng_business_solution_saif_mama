<?php

namespace App\Models;

use App\Support\BanglaText;
use App\Support\Digits;
use App\Support\PhoneNumber;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * Someone the shop trades with.
 *
 * @property int $id
 * @property string $name
 * @property bool $is_active
 */
abstract class Person extends Model
{
    /** @use HasFactory<Factory<static>> */
    use HasFactory;

    protected $guarded = ['id'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['is_active' => 'boolean'];
    }

    /**
     * People offered in new entries.
     *
     * @param  Builder<static>  $query
     */
    #[Scope]
    protected function active(Builder $query): void
    {
        $query->where('is_active', true);
    }

    /**
     * Columns that hold a number a person can be found by.
     *
     * @return list<string>
     */
    protected function numberColumns(): array
    {
        return ['phone'];
    }

    /**
     * @param  Builder<static>  $query
     */
    #[Scope]
    protected function search(Builder $query, string $typed): void
    {
        $text = trim(BanglaText::normalize($typed));

        if ($text === '') {
            return;
        }

        $digits = preg_replace('/\D/', '', Digits::western($text));

        $query->where(function (Builder $query) use ($text, $digits): void {
            $query->whereLike('name', '%'.addcslashes($text, '%_\\').'%');

            if ($digits !== '' && preg_match('/\p{L}/u', $text) !== 1) {
                foreach ($this->numberColumns() as $column) {
                    $query->orWhereLike($column, "%{$digits}%");
                }

                $query->orWhere('phone', PhoneNumber::normalize($text));
            }
        });
    }
}
