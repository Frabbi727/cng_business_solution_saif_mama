<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property string $phone
 * @property string $nid
 */
class Customer extends Person
{
    /**
     * @return HasMany<Contract, $this>
     */
    public function contracts(): HasMany
    {
        return $this->hasMany(Contract::class);
    }

    protected function numberColumns(): array
    {
        return ['phone', 'nid'];
    }
}
