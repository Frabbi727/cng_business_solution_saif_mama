<?php

namespace App\Actions\Parts;

use App\Actions\Customers\RecordCustomerAdvance;
use App\Actions\DocumentCorrection;
use App\Ledger\Document;
use App\Models\BakiEvent;
use App\Models\PartReturn;
use App\Models\PartSale;
use App\Services\PartReplay;
use App\Services\PartSaleCalculator;
use App\Support\Money;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

class CorrectPartSale extends DocumentCorrection
{
    protected function find(int $id): PartSale
    {
        return PartSale::query()->findOrFail($id);
    }

    /**
     * @param  PartSale  $document
     */
    protected function validate(Model&Document $document, array $data): array
    {
        $clean = app(SellParts::class)->validate($data, $document);
        $events = $this->standingEvents($document);
        $changedBaki = $events->contains(fn (BakiEvent $event): bool => ! $event instanceof PartReturn || Money::compare($event->refund, $event->value) !== 0);

        if ($clean['customer_id'] === null && $changedBaki) {
            throw ValidationException::withMessages(['customer_id' => __('parts.changed_baki_needs_customer')]);
        }

        $tooEarly = $events->first(fn (BakiEvent $event): bool => $event->date->lessThan($clean['date']));

        if ($tooEarly !== null) {
            throw ValidationException::withMessages(['date' => __('cng.event_before_sale', ['event' => $tooEarly->entryTitle(), 'date' => $tooEarly->date->format('d/m/Y')])]);
        }

        return $clean;
    }

    /**
     * @param  PartSale  $document
     */
    protected function change(Model&Document $document, array $clean): void
    {
        app(SellParts::class)->write($document, $clean);
        app(PartSaleCalculator::class)->refuseOverpaid($document);

        // They follow the sale to another customer.
        foreach ($this->standingEvents($document) as $event) {
            $this->ledger->sync($event);
        }
    }

    /**
     * The sale never happened, so nobody paid for it either.
     *
     * @param  PartSale  $document
     */
    protected function delete(Model&Document $document, string $reason): void
    {
        $events = $this->standingEvents($document);
        $return = $events->first(fn (BakiEvent $event): bool => $event instanceof PartReturn);

        // Goods that came back prove there was a sale.
        if ($return !== null) {
            throw ValidationException::withMessages(['item' => __('parts.has_return', ['date' => $return->date->format('d/m/Y')])]);
        }

        $document->save();
        $events->each(fn (BakiEvent $event): bool => $event->update($document->only(['cancelled_at', 'cancelled_by', 'cancel_reason'])));

        app(PartReplay::class)->run($document->items()->pluck('part_id'));

        foreach ([$document, ...$events] as $deleted) {
            $this->ledger->sync($deleted);
        }

        app(RecordCustomerAdvance::class)->refuseOverspent([$document->customer_id]);
    }

    /**
     * @return Collection<int, BakiEvent>
     */
    private function standingEvents(PartSale $sale): Collection
    {
        return $sale->events()->reject(fn (BakiEvent $event): bool => $event->isCancelled())
            ->each(fn (BakiEvent $event) => $event instanceof PartReturn ? $event->loadMissing('items') : null)->values();
    }
}
