<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\ValidationException;

/**
 * A name the owner can add, rename, switch off or delete.
 *
 * @property int $id
 * @property string $name
 * @property bool $is_active
 */
abstract class ListItem extends Model
{
    protected $guarded = ['id'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['is_active' => 'boolean'];
    }

    /**
     * Items offered in new entries.
     *
     * @param  Builder<static>  $query
     */
    #[Scope]
    protected function active(Builder $query): void
    {
        $query->where('is_active', true);
    }

    /**
     * The app itself needs this item, so it can be renamed but not removed or switched off.
     */
    public function isProtected(): bool
    {
        return false;
    }

    /**
     * @throws ValidationException
     */
    public function refuseIfProtected(): void
    {
        if ($this->isProtected()) {
            throw ValidationException::withMessages(['item' => __('settings.item_protected')]);
        }
    }
}
