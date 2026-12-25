<?php

namespace App\Livewire\Cng;

use App\Models\CngUnit;
use App\Services\UnitCostBreakdown;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Locked;
use Livewire\Component;

class UnitPage extends Component
{
    #[Locked]
    public int $unitId;

    public function mount(CngUnit $cngUnit): void
    {
        $this->unitId = $cngUnit->id;
    }

    public function render(): View
    {
        $isOwner = Gate::allows('owner');
        $unit = CngUnit::query()->with(['brand', 'cngModel', 'color', 'contracts' => fn ($query) => $query->with('customer')->standing()->orderBy('sequence')])->findOrFail($this->unitId);

        return view('livewire.cng.unit-page', [
            'unit' => $unit,
            'isOwner' => $isOwner,
            'costs' => $isOwner ? app(UnitCostBreakdown::class)->of($unit) : null,
        ])->title($unit->name())->layoutData(['heading' => __('menu.cng_stock'), 'back' => route('cng.stock')]);
    }
}
