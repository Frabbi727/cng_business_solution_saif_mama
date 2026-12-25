<?php

namespace App\Livewire\Parts;

use App\Actions\Parts\CorrectPartAdjustment;
use App\Ledger\Document;
use App\Livewire\Concerns\EditsDocument;
use App\Livewire\Concerns\PicksOnePart;
use App\Models\PartAdjustment;
use App\Support\Quantity;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Model;
use Livewire\Component;

class EditPartAdjustmentPage extends Component
{
    use EditsDocument, PicksOnePart;

    public function mount(PartAdjustment $partAdjustment): void
    {
        $this->open($partAdjustment->id);
    }

    protected function document(): PartAdjustment
    {
        return PartAdjustment::query()->with(['part', 'creator', 'canceller'])->findOrFail($this->documentId);
    }

    protected function correction(): string
    {
        return CorrectPartAdjustment::class;
    }

    /**
     * @param  PartAdjustment  $document
     */
    protected function fieldsOf(Model&Document $document): array
    {
        return [
            'date' => $document->date->toDateString(), 'part_id' => (string) $document->part_id, 'kind' => $document->reason->value,
            'qty' => Quantity::format($document->counted_qty ?? ltrim($document->qty_change, '-')), 'note' => (string) $document->note,
        ];
    }

    public function render(): View
    {
        $adjustment = $this->document();

        return view('livewire.parts.edit-part-adjustment-page', [...$this->onePartOptions(), 'adjustment' => $adjustment])->title($adjustment->entryTitle())->layoutData(['back' => route('parts.count')]);
    }
}
