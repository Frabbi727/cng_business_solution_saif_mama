<?php

namespace App\Actions\Customers;

use App\Actions\DocumentCorrection;
use App\Ledger\Document;
use App\Models\CustomerAdvance;
use Illuminate\Database\Eloquent\Model;

class CorrectCustomerAdvance extends DocumentCorrection
{
    protected function find(int $id): CustomerAdvance
    {
        return CustomerAdvance::query()->findOrFail($id);
    }

    /**
     * @param  CustomerAdvance  $document
     */
    protected function validate(Model&Document $document, array $data): array
    {
        return app(RecordCustomerAdvance::class)->validate($data, $document);
    }

    /**
     * @param  CustomerAdvance  $document
     */
    protected function change(Model&Document $document, array $clean): void
    {
        app(RecordCustomerAdvance::class)->write($document, $clean);
    }

    /**
     * @param  CustomerAdvance  $document
     */
    protected function delete(Model&Document $document, string $reason): void
    {
        $document->save();
        $this->ledger->sync($document);
        app(RecordCustomerAdvance::class)->refuseOverspent([$document->customer_id]);
    }
}
