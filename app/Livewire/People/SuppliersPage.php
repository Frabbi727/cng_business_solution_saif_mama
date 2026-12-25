<?php

namespace App\Livewire\People;

use App\Livewire\Concerns\OwnerOnly;
use App\Models\Supplier;
use App\Services\LedgerService;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

class SuppliersPage extends Component
{
    use OwnerOnly, WithPagination;

    #[Url]
    public string $search = '';

    public function updatedSearch(): void
    {
        $this->resetPage();
    }

    public function render(LedgerService $ledger): View
    {
        $suppliers = Supplier::query()->search($this->search)->orderByDesc('is_active')->orderBy('name')->orderBy('id')->paginate(25);

        return view('livewire.people.suppliers-page', [
            'suppliers' => $suppliers,
            'balances' => $ledger->supplierBalances($suppliers->modelKeys()),
        ])->title(__('menu.people_suppliers'));
    }
}
