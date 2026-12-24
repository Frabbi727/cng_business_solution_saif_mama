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
}
