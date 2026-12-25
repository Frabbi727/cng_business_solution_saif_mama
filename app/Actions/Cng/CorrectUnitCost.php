<?php

namespace App\Actions\Cng;

use App\Actions\DocumentCorrection;
use App\Ledger\Document;
use App\Models\CngUnitCost;
use App\Services\UnitReplay;
use Illuminate\Database\Eloquent\Model;

class CorrectUnitCost extends DocumentCorrection
{
    protected function find(int $id): CngUnitCost
    {
        return CngUnitCost::query()->findOrFail($id);
    }

    /**
     * @param  CngUnitCost  $document
     */
    protected function validate(Model&Document $document, array $data): array
    {
        return app(AddUnitCosts::class)->validate($data, $document->unit, $document);
    }

    /**
     * @param  CngUnitCost  $document
     */
    protected function change(Model&Document $document, array $clean): void
    {
        app(AddUnitCosts::class)->write($document, $clean);
    }

    /**
     * @param  CngUnitCost  $document
     */
    protected function delete(Model&Document $document, string $reason): void
    {
        $document->save();
        $this->ledger->sync($document);
        app(UnitReplay::class)->run($document->unit);
    }
}
