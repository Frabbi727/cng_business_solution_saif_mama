<?php

namespace App\Actions\Loans;

use App\Actions\DocumentCorrection;
use App\Ledger\Document;
use App\Models\LoanEntry;
use Carbon\CarbonImmutable;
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
        $this->movePlan($document, $clean['date']);
        app(SaveLoanEntry::class)->write($document, $clean);
    }

    /**
     * The first plan starts with the first entry of the loan, so a corrected day moves both.
     */
    private function movePlan(LoanEntry $entry, CarbonImmutable $date): void
    {
        $plan = $entry->loan->plans()->orderBy('id')->first();
        $isFirst = $entry->id === (int) $entry->loan->entries()->min('id');

        if ($isFirst && $plan !== null && $plan->starts_on->equalTo($entry->date) && $date->lessThanOrEqualTo($plan->first_due_date)) {
            $plan->update(['starts_on' => $date]);
        }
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
