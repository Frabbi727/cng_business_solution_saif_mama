<?php

namespace App\Actions\Lending;

use App\Actions\DocumentCorrection;
use App\Ledger\Document;
use App\Models\Lending;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\ValidationException;

class CorrectLending extends DocumentCorrection
{
    protected function find(int $id): Lending
    {
        return Lending::query()->findOrFail($id);
    }

    /**
     * @param  Lending  $document
     */
    protected function validate(Model&Document $document, array $data): array
    {
        return app(LendMoney::class)->validate([...$data, 'new_borrower' => null], $document);
    }

    /**
     * @param  Lending  $document
     */
    protected function change(Model&Document $document, array $clean): void
    {
        app(LendMoney::class)->write($document, $clean);
    }

    /**
     * @param  Lending  $document
     *
     * @throws ValidationException when money already came back
     */
    protected function delete(Model&Document $document, string $reason): void
    {
        if ($document->collections()->standing()->exists()) {
            throw ValidationException::withMessages(['item' => __('loans.delete_back_first')]);
        }

        $document->save();
        $this->ledger->sync($document);
    }
}
