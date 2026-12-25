<?php

namespace App\Actions\Expenses;

use App\Actions\DocumentCorrection;
use App\Ledger\Document;
use App\Models\Expense;
use Illuminate\Database\Eloquent\Model;

class CorrectExpense extends DocumentCorrection
{
    protected function find(int $id): Expense
    {
        return Expense::query()->findOrFail($id);
    }

    /**
     * @param  Expense  $document
     */
    protected function validate(Model&Document $document, array $data): array
    {
        return app(RecordExpense::class)->validate($data, $document);
    }

    /**
     * @param  Expense  $document
     */
    protected function change(Model&Document $document, array $clean): void
    {
        app(RecordExpense::class)->write($document, $clean);
    }

    /**
     * The expense never happened, so nothing was paid for it either.
     *
     * @param  Expense  $document
     */
    protected function delete(Model&Document $document, string $reason): void
    {
        $document->save();
        $this->ledger->sync($document);

        foreach ($document->payments()->standing()->get() as $payment) {
            $payment->update($document->only(['cancelled_at', 'cancelled_by', 'cancel_reason']));
            $this->ledger->sync($payment);
        }
    }
}
