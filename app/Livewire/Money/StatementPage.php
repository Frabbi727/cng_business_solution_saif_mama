<?php

namespace App\Livewire\Money;

use App\Livewire\Concerns\OwnerOnly;
use App\Livewire\Concerns\WithFilters;
use App\Models\MoneyAccount;
use App\Services\ReportService;
use Illuminate\Contracts\View\View;
use Livewire\Component;

class StatementPage extends Component
{
    use OwnerOnly, WithFilters;

    public MoneyAccount $moneyAccount;

    public function render(ReportService $reports): View
    {
        $days = $this->chosenDays();
        $statement = $days === null ? null : $reports->statement($this->moneyAccount, ...$days);

        return view('livewire.money.statement-page', [
            'statement' => $statement,
            'rows' => $statement === null ? null : $this->page($statement['rows'], 'date'),
        ])->title(__('money.statement_of', ['name' => $this->moneyAccount->name]))->layoutData(['back' => route('money.accounts')]);
    }
}
