<?php

namespace App\Actions\Parts;

use App\Actions\DocumentCorrection;
use App\Ledger\Document;
use App\Models\PartSaleWaiver;
use Illuminate\Database\Eloquent\Model;

class CorrectPartSaleWaiver extends DocumentCorrection
{
    protected function find(int $id): PartSaleWaiver
    {
        return PartSaleWaiver::query()->findOrFail($id);
    }

    /**
     * @param  PartSaleWaiver  $document
     */
    protected function validate(Model&Document $document, array $data): array
    {
        return app(WaivePartSale::class)->validate($data, $document->partSale, $document);
    }

    /**
     * @param  PartSaleWaiver  $document
     */
    protected function change(Model&Document $document, array $clean): void
    {
        app(WaivePartSale::class)->write($document, $clean);
    }

    /**
     * @param  PartSaleWaiver  $document
     */
    protected function delete(Model&Document $document, string $reason): void
    {
        $document->save();
        $this->ledger->sync($document);
    }
}
