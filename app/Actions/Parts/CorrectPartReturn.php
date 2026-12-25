<?php

namespace App\Actions\Parts;

use App\Actions\DocumentCorrection;
use App\Ledger\Document;
use App\Models\PartReturn;
use App\Services\PartReplay;
use Illuminate\Database\Eloquent\Model;

class CorrectPartReturn extends DocumentCorrection
{
    protected function find(int $id): PartReturn
    {
        return PartReturn::query()->with(PartReturn::entryRelations())->findOrFail($id);
    }

    /**
     * @param  PartReturn  $document
     */
    protected function validate(Model&Document $document, array $data): array
    {
        return app(ReturnParts::class)->validate($data, $document);
    }

    /**
     * @param  PartReturn  $document
     */
    protected function change(Model&Document $document, array $clean): void
    {
        app(ReturnParts::class)->write($document, $clean);
    }

    /**
     * @param  PartReturn  $document
     */
    protected function delete(Model&Document $document, string $reason): void
    {
        $document->save();
        app(PartReplay::class)->run($document->items()->pluck('part_id'));
        $this->ledger->sync($document);
    }
}
