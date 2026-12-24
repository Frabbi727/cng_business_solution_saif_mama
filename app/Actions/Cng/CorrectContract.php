<?php

namespace App\Actions\Cng;

use App\Actions\DocumentCorrection;
use App\Ledger\Document;
use App\Models\CngUnit;
use App\Models\Contract;
use App\Models\ContractEvent;
use App\Models\ContractReturn;
use App\Services\ContractReplay;
use App\Services\UnitReplay;
use App\Support\DocumentColumns;
use Illuminate\Database\Eloquent\Model;

class CorrectContract extends DocumentCorrection
{
    protected function find(int $id): Contract
    {
        return Contract::query()->findOrFail($id);
    }

    /**
     * @param  Contract  $document
     */
    protected function validate(Model&Document $document, array $data): array
    {
        return app(SellCng::class)->validate($data, $document);
    }

    /**
     * @param  Contract  $document
     */
    protected function change(Model&Document $document, array $clean): void
    {
        $oldUnitId = $document->cng_unit_id;

        if ($oldUnitId !== $clean['cng_unit_id']) {
            $this->moveToEndOfDay($document);
        }

        app(SellCng::class)->write($document, $clean);

        if ($oldUnitId !== $clean['cng_unit_id']) {
            app(UnitReplay::class)->run(CngUnit::query()->findOrFail($oldUnitId));
        }
    }

    /**
     * On another CNG the old place among the entries means nothing. The sale, and then its return, come last on their day.
     */
    private function moveToEndOfDay(Contract $contract): void
    {
        $contract->sequence = DocumentColumns::nextSequence();
        $contract->events()->first(fn (ContractEvent $event): bool => $event instanceof ContractReturn && ! $event->isCancelled())
            ?->update(['sequence' => DocumentColumns::nextSequence()]);
    }

    /**
     * The sale never happened, so nothing on it happened either.
     *
     * @param  Contract  $document
     */
    protected function delete(Model&Document $document, string $reason): void
    {
        $document->save();

        foreach ($document->events()->reject(fn (ContractEvent $event): bool => $event->isCancelled()) as $event) {
            $event->update($document->only(['cancelled_at', 'cancelled_by', 'cancel_reason']));
            $this->ledger->sync($event);
        }

        app(UnitReplay::class)->run($document->unit()->firstOrFail());
        app(ContractReplay::class)->run($document);
    }
}
