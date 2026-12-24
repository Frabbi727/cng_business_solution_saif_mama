<?php

namespace App\Actions\Cng;

use App\Actions\DocumentCorrection;
use App\Ledger\Document;
use App\Models\ContractEvent;
use App\Services\ContractReplay;
use Illuminate\Database\Eloquent\Model;

/**
 * Corrects or deletes something that happened on a contract after the sale, then replays the contract.
 */
abstract class CorrectContractEvent extends DocumentCorrection
{
    /**
     * The change that made this event.
     */
    abstract protected function maker(ContractEvent $event): ContractChange;

    /**
     * @param  ContractEvent  $document
     */
    protected function validate(Model&Document $document, array $data): array
    {
        return $this->maker($document)->validate($data, $document->contract, $document);
    }

    /**
     * @param  ContractEvent  $document
     */
    protected function change(Model&Document $document, array $clean): void
    {
        $this->maker($document)->write($document->contract, $clean, $document);
        $document->refresh();
    }

    /**
     * @param  ContractEvent  $document
     */
    protected function delete(Model&Document $document, string $reason): void
    {
        $document->save();
        $this->ledger->sync($document);
        app(ContractReplay::class)->run($document->contract);
    }
}
