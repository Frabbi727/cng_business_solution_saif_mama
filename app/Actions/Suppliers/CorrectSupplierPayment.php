<?php

namespace App\Actions\Suppliers;

use App\Actions\DocumentCorrection;
use App\Ledger\Document;
use App\Models\SupplierPayment;
use Illuminate\Database\Eloquent\Model;

class CorrectSupplierPayment extends DocumentCorrection
{
    protected function find(int $id): SupplierPayment
    {
        return SupplierPayment::query()->findOrFail($id);
    }

    /**
     * @param  SupplierPayment  $document
     */
    protected function validate(Model&Document $document, array $data): array
    {
        return app(PaySupplier::class)->validate($data, $document);
    }

    /**
     * @param  SupplierPayment  $document
     */
    protected function change(Model&Document $document, array $clean): void
    {
        app(PaySupplier::class)->write($document, $clean);
    }

    protected function delete(Model&Document $document, string $reason): void
    {
        $document->save();
        $this->ledger->sync($document);
    }
}
