<?php

namespace App\Models;

use App\Enums\BrandUse;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Brand extends ListItem
{
    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [...parent::casts(), 'used_for' => BrandUse::class];
    }

    /**
     * @return HasMany<CngModel, $this>
     */
    public function cngModels(): HasMany
    {
        return $this->hasMany(CngModel::class);
    }
}
