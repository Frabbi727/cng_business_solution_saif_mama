<?php

namespace App\Livewire\People;

use App\Livewire\Concerns\EditsPerson;
use App\Livewire\Concerns\OwnerOnly;
use App\Models\Supplier;
use App\Services\LedgerService;
use App\Services\ReportService;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Livewire\WithPagination;

class SupplierPage extends Component
{
    use EditsPerson, OwnerOnly, WithPagination;

    #[Locked]
    public Supplier $supplier;

    protected function person(): Supplier
    {
        return $this->supplier;
    }

    protected function listRoute(): string
    {
        return 'people.suppliers';
    }

    public function render(LedgerService $ledger, ReportService $reports): View
    {
        return view('livewire.people.supplier-page', [
            'balance' => $ledger->supplierBalance($this->supplier),
            'history' => $reports->partyHistory($this->supplier),
        ])->title($this->supplier->name)->layoutData(['heading' => __('menu.people_suppliers'), 'back' => route('people.suppliers')]);
    }
}
