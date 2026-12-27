<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Someone the owner lent money to. Kept apart from the customers, so a private loan never mixes with shop dues.
 *
 * @property ?string $phone
 * @property ?string $note
 */
class Borrower extends Person
{
    protected function casts(): array
    {
        return [];
    }

    /**
     * @return HasMany<Lending, $this>
     */
    public function lendings(): HasMany
    {
        return $this->hasMany(Lending::class);
    }
}
