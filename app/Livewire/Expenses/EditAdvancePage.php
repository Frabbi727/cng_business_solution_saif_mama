<?php

namespace App\Livewire\Expenses;

use App\Actions\Expenses\CorrectAdvance;
use App\Ledger\Document;
use App\Livewire\Concerns\EditsDocument;
use App\Livewire\Concerns\HasAdvanceForm;
use App\Models\StaffAdvance;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Model;
use Livewire\Component;

class EditAdvancePage extends Component
{
    use EditsDocument, HasAdvanceForm;

    public function mount(StaffAdvance $staffAdvance): void
    {
        $this->open($staffAdvance->id);
    }

    protected function document(): StaffAdvance
    {
        return StaffAdvance::query()->with(['staff', 'paymentLines', 'creator', 'canceller'])->findOrFail($this->documentId);
    }

    protected function correction(): string
    {
        return CorrectAdvance::class;
    }

    /**
     * @param  StaffAdvance  $document
     */
    protected function fieldsOf(Model&Document $document): array
    {
        return [
            'staff_id' => (string) $document->staff_id, 'amount' => $document->amount, 'date' => $document->date->toDateString(),
            'note' => (string) $document->note, 'lines' => $this->typedLines($document->paymentLines),
        ];
    }

    public function render(): View
    {
        $advance = $this->document();

        return view('livewire.expenses.edit-advance-page', [
            'advance' => $advance, 'staff' => $this->staffOptions($advance->staff_id), 'accounts' => $this->moneyAccounts($advance->paymentLines->pluck('money_account_id')),
        ])->title($advance->entryTitle())->layoutData(['back' => route('expenses.staff.show', $advance->staff)]);
    }
}
