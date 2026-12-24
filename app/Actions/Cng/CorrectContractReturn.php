<?php

namespace App\Actions\Cng;

use App\Ledger\Document;
use App\Models\ContractEvent;
use App\Models\ContractReturn;
use App\Services\UnitReplay;
use Illuminate\Database\Eloquent\Model;

class CorrectContractReturn extends CorrectContractEvent
{
    protected function find(int $id): ContractReturn
    {
        return ContractReturn::query()->findOrFail($id);
    }

    protected function maker(ContractEvent $event): ContractChange
    {
        return app(ReturnCng::class);
    }

    /**
     * @param  ContractReturn  $document
     */
    protected function delete(Model&Document $document, string $reason): void
    {
        // The CNG first: when it was sold again, this return cannot go away.
        $document->save();
        app(UnitReplay::class)->run($document->contract->unit()->firstOrFail());
        parent::delete($document, $reason);
    }
}
