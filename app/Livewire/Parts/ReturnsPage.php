<?php

namespace App\Livewire\Parts;

use App\Livewire\Concerns\OwnerOnly;
use App\Livewire\Concerns\WithFilters;
use App\Models\PartReturn;
use Illuminate\Contracts\View\View;
use Livewire\Component;

/**
 * Goods that customers brought back.
 */
class ReturnsPage extends Component
{
    use OwnerOnly, WithFilters;

    public function render(): View
    {
        $returns = PartReturn::query()->standing()->with(['partSale.customer', 'items.part.brand', 'items.part.unit']);
        $this->filterDates($returns, 'date');

        return view('livewire.parts.returns-page', ['returns' => $this->page($returns, 'date')])->title(__('menu.parts_returns'));
    }
}
