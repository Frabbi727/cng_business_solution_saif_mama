<?php

namespace App\Actions\Parts;

use App\Actions\DocumentCorrection;
use App\Enums\Division;
use App\Ledger\Document;
use App\Models\Purchase;
use App\Services\PartReplay;
use Illuminate\Database\Eloquent\Model;

class CorrectPartsPurchase extends DocumentCorrection
{
    protected function find(int $id): Purchase
    {
        return Purchase::query()->where('division', Division::Parts)->findOrFail($id);
    }

    /**
     * @param  Purchase  $document
     */
    protected function validate(Model&Document $document, array $data): array
    {
        return app(BuyParts::class)->validate($data, $document);
    }

    /**
     * @param  Purchase  $document
     */
    protected function change(Model&Document $document, array $clean): void
    {
        app(BuyParts::class)->write($document, $clean);
    }

    /**
     * @param  Purchase  $document
     */
    protected function delete(Model&Document $document, string $reason): void
    {
        $document->save();
        app(PartReplay::class)->run($document->items()->pluck('part_id'));
        $this->ledger->sync($document);
    }
}
