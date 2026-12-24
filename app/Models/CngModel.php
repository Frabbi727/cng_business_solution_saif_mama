<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CngModel extends ListItem
{
    /**
     * @return BelongsTo<Brand, $this>
     */
    public function parent(): BelongsTo
    {
        return $this->belongsTo(Brand::class, 'brand_id');
    }
}
