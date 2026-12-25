<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Something that happened on a contract after the sale. ContractReplay goes through them in order.
 */
abstract class ContractEvent extends BakiEvent
{
    /**
     * @return BelongsTo<Contract, $this>
     */
    public function contract(): BelongsTo
    {
        return $this->belongsTo(Contract::class);
    }

    public function bill(): Contract|PartSale
    {
        return $this->contract;
    }

    public static function entryRelations(): array
    {
        return ['contract', 'paymentLines'];
    }
}
