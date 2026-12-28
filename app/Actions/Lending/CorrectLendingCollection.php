<?php

namespace App\Actions\Lending;

use App\Actions\DocumentCorrection;
use App\Ledger\Document;
use App\Models\LendingCollection;
use Illuminate\Database\Eloquent\Model;

class CorrectLendingCollection extends DocumentCorrection
{
    protected function find(int $id): LendingCollection
    {
        return LendingCollection::query()->findOrFail($id);
    }

    /**
     * @param  LendingCollection  $document
     */
    protected function validate(Model&Document $document, array $data): array
    {
        return app(ReceiveLending::class)->validate($data, $document);
    }

    /**
     * @param  LendingCollection  $document
     */
    protected function change(Model&Document $document, array $clean): void
    {
        app(ReceiveLending::class)->write($document, $clean);
    }

    protected function delete(Model&Document $document, string $reason): void
    {
        $document->save();
        $this->ledger->sync($document);
    }
}
