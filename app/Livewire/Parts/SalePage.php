<?php

namespace App\Livewire\Parts;

use App\Models\PartSale;
use App\Services\PartSaleCalculator;
use App\Support\Money;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Locked;
use Livewire\Component;

class SalePage extends Component
{
    #[Locked]
    public int $saleId;

    public function mount(PartSale $partSale): void
    {
        $this->saleId = $partSale->id;
    }

    public function render(PartSaleCalculator $calculator): View
    {
        $sale = PartSale::query()->with(['customer', 'items.part.brand', 'items.part.unit', 'creator', 'canceller'])->findOrFail($this->saleId);
        $cost = Gate::allows('owner') ? Money::sum($sale->items->pluck('cost_total')) : null;

        return view('livewire.parts.sale-page', [
            'sale' => $sale,
            'sums' => $calculator->sums([$sale->id])[$sale->id],
            'cost' => $cost,
            'profit' => $cost === null ? null : Money::sub($sale->total, $cost),
        ])->title($sale->sale_no);
    }
}
