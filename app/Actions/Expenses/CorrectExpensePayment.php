<?php

namespace App\Actions\Expenses;

use App\Actions\DocumentCorrection;
use App\Ledger\Document;
use App\Models\ExpensePayment;
use Illuminate\Database\Eloquent\Model;

class CorrectExpensePayment extends DocumentCorrection
{
    protected function find(int $id): ExpensePayment
    {
        return ExpensePayment::query()->findOrFail($id);
    }

    /**
     * @param  ExpensePayment  $document
     */
    protected function validate(Model&Document $document, array $data): array
    {
        return app(PayExpense::class)->validate($data, $document->expense, $document);
    }

    /**
     * @param  ExpensePayment  $document
     */
    protected function change(Model&Document $document, array $clean): void
    {
        app(PayExpense::class)->write($document, $clean);
    }

    protected function delete(Model&Document $document, string $reason): void
    {
        $document->save();
        $this->ledger->sync($document);
    }
}
