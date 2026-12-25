<?php

namespace App\Actions\Expenses;

use App\Actions\DocumentCorrection;
use App\Ledger\Document;
use App\Models\StaffAdvance;
use Illuminate\Database\Eloquent\Model;

class CorrectAdvance extends DocumentCorrection
{
    protected function find(int $id): StaffAdvance
    {
        return StaffAdvance::query()->findOrFail($id);
    }

    /**
     * @param  StaffAdvance  $document
     */
    protected function validate(Model&Document $document, array $data): array
    {
        return app(GiveAdvance::class)->validate($data, $document);
    }

    /**
     * @param  StaffAdvance  $document
     */
    protected function change(Model&Document $document, array $clean): void
    {
        app(GiveAdvance::class)->write($document, $clean);
    }

    /**
     * @param  StaffAdvance  $document
     */
    protected function delete(Model&Document $document, string $reason): void
    {
        $document->save();
        $this->ledger->sync($document);
        app(GiveAdvance::class)->refuseOverused([$document->staff_id]);
    }
}
