<?php

namespace App\Livewire\Reports;

use App\Livewire\Concerns\OwnerOnly;
use App\Livewire\Concerns\WithFilters;
use App\Services\ReportService;
use Illuminate\Contracts\View\View;
use Livewire\Component;

class ProfitPage extends Component
{
    use OwnerOnly, WithFilters;

    public function render(ReportService $reports): View
    {
        $days = $this->chosenDays();

        return view('livewire.reports.profit-page', [
            'profit' => $days === null ? null : $reports->profit(...$days),
            'months' => $days === null ? [] : $reports->profitByMonth(...$days),
        ])->title(__('menu.reports_profit'));
    }
}
