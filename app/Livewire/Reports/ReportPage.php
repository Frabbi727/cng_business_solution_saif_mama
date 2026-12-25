<?php

namespace App\Livewire\Reports;

use App\Enums\Report;
use App\Livewire\Concerns\OwnerOnly;
use App\Livewire\Concerns\WithFilters;
use App\Services\ReportTables;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * Every report that is one table. The route says which.
 */
class ReportPage extends Component
{
    use OwnerOnly, WithFilters;

    #[Locked]
    public Report $report;

    public function mount(Report $report): void
    {
        $this->report = $report;
    }

    public function render(ReportTables $tables): View
    {
        $days = $this->report->isAboutNow() ? [today()->toImmutable(), today()->toImmutable()] : $this->chosenDays();
        $table = $days === null ? null : $tables->make($this->report, ...$days);

        return view('livewire.reports.report-page', [
            'table' => $table,
            'rows' => $table?->page($this->getPage(), $this->report === Report::TrialBalance ? 500 : 25),
        ])->title($this->report->label());
    }
}
