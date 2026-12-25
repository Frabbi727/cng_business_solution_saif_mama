<?php

namespace App\Actions\Parts;

use App\Actions\DocumentCorrection;
use App\Ledger\Document;
use App\Models\PartAdjustment;
use App\Services\PartReplay;
use Illuminate\Database\Eloquent\Model;

class CorrectPartAdjustment extends DocumentCorrection
{
    protected function find(int $id): PartAdjustment
    {
        return PartAdjustment::query()->findOrFail($id);
    }

    /**
     * @param  PartAdjustment  $document
     */
    protected function validate(Model&Document $document, array $data): array
    {
        return app(AdjustStock::class)->validate($data, $document);
    }

    /**
     * @param  PartAdjustment  $document
     */
    protected function change(Model&Document $document, array $clean): void
    {
        app(AdjustStock::class)->write($document, $clean);
    }

    /**
     * @param  PartAdjustment  $document
     */
    protected function delete(Model&Document $document, string $reason): void
    {
        $document->save();
        app(PartReplay::class)->run([$document->part_id]);
        $this->ledger->sync($document);
    }
}
