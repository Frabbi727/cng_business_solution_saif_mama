<?php

namespace App\Livewire\Parts;

use App\Livewire\Concerns\OwnerOnly;
use App\Livewire\Concerns\WithFilters;
use App\Models\PartAdjustment;
use Illuminate\Contracts\View\View;
use Livewire\Component;

/**
 * Counts of the stock and damaged goods.
 */
class CountsPage extends Component
{
    use OwnerOnly, WithFilters;

    public function render(): View
    {
        $adjustments = PartAdjustment::query()->standing()->with(['part.brand', 'part.unit']);
        $this->filterDates($adjustments, 'date');

        return view('livewire.parts.counts-page', ['adjustments' => $this->page($adjustments, 'date')])->title(__('menu.parts_count'));
    }
}
