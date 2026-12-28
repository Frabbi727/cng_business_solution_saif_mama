<?php

namespace App\Actions\Loans;

use App\Actions\DocumentCorrection;
use App\Ledger\Document;
use App\Models\LoanEntry;
use Illuminate\Database\Eloquent\Model;

class CorrectLoanEntry extends DocumentCorrection
{
    protected function find(int $id): LoanEntry
    {
        return LoanEntry::query()->with('loan')->findOrFail($id);
    }

    /**
     * @param  LoanEntry  $document
     */
    protected function validate(Model&Document $document, array $data): array
    {
        return app(SaveLoanEntry::class)->validate($document->type, $document->loan, $data, $document);
    }

    /**
     * @param  LoanEntry  $document
     */
    protected function change(Model&Document $document, array $clean): void
    {
        app(SaveLoanEntry::class)->write($document, $clean);
    }

    /**
     * @param  LoanEntry  $document
     */
    protected function delete(Model&Document $document, string $reason): void
    {
        $document->save();
        $this->ledger->sync($document);
        app(SaveLoanEntry::class)->refuseTooMuchPaid($document);
    }
}
