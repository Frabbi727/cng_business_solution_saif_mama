<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A category, or a sub-category when it has a parent. One level only.
 */
class PartCategory extends ListItem
{
    /**
     * @return BelongsTo<PartCategory, $this>
     */
    public function parent(): BelongsTo
    {
        return $this->belongsTo(self::class, 'parent_id');
    }

    /**
     * With its main category in front, when it has one.
     */
    public function fullName(): string
    {
        return $this->parent === null ? $this->name : "{$this->parent->name}: {$this->name}";
    }
}
