<?php

namespace App\Actions\Parts;

use App\Actions\DocumentCorrection;
use App\Ledger\Document;
use App\Models\SupplierReturn;
use App\Services\PartReplay;
use Illuminate\Database\Eloquent\Model;

class CorrectSupplierReturn extends DocumentCorrection
{
    protected function find(int $id): SupplierReturn
    {
        return SupplierReturn::query()->with(SupplierReturn::entryRelations())->findOrFail($id);
    }

    /**
     * @param  SupplierReturn  $document
     */
    protected function validate(Model&Document $document, array $data): array
    {
        return app(ReturnToSupplier::class)->validate($data, $document);
    }

    /**
     * @param  SupplierReturn  $document
     */
    protected function change(Model&Document $document, array $clean): void
    {
        app(ReturnToSupplier::class)->write($document, $clean);
    }

    /**
     * @param  SupplierReturn  $document
     */
    protected function delete(Model&Document $document, string $reason): void
    {
        $document->save();
        app(PartReplay::class)->run($document->items()->pluck('part_id'));
        $this->ledger->sync($document);
    }
}
