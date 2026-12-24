<?php

namespace App\Livewire\Cng;

use App\Models\Contract;
use App\Services\ContractCalculator;
use App\Support\Money;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Locked;
use Livewire\Component;

class ContractPage extends Component
{
    #[Locked]
    public int $contractId;

    public function mount(Contract $contract): void
    {
        $this->contractId = $contract->id;
    }

    public function render(ContractCalculator $calculator): View
    {
        $contract = Contract::query()->with(['customer', 'unit.brand', 'unit.cngModel', 'unit.color', 'installments', 'creator', 'canceller', 'paymentLines.moneyAccount'])->findOrFail($this->contractId);

        return view('livewire.cng.contract-page', [
            'contract' => $contract,
            'due' => $calculator->due($contract),
            'schedule' => $calculator->schedule($contract),
            'profit' => Gate::allows('owner') ? Money::sub($contract->netPrice(), $contract->unit_cost) : null,
        ])->title($contract->contract_no);
    }
}
