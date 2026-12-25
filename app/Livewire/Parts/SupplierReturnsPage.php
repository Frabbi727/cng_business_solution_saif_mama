<?php

namespace App\Livewire\Parts;

use App\Livewire\Concerns\OwnerOnly;
use App\Livewire\Concerns\WithFilters;
use App\Models\SupplierReturn;
use Illuminate\Contracts\View\View;
use Livewire\Component;

class SupplierReturnsPage extends Component
{
    use OwnerOnly, WithFilters;

    public function render(): View
    {
        $returns = SupplierReturn::query()->standing()->with(['supplier', 'items.part.brand', 'items.part.unit']);
        $this->filterDates($returns, 'date');

        return view('livewire.parts.supplier-returns-page', ['returns' => $this->page($returns, 'date')])->title(__('menu.parts_supplier_returns'));
    }
}
