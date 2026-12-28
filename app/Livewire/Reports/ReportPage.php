<?php

namespace App\Livewire\Reports;

use App\Enums\Report;
use App\Livewire\Concerns\OwnerOnly;
use App\Livewire\Concerns\WithFilters;
use App\Models\Account;
use App\Services\ReportTables;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Url;
use Livewire\Component;

/**
 * Every report that is one table. The route says which.
 */
class ReportPage extends Component
{
    use OwnerOnly, WithFilters;

    #[Locked]
    public Report $report;

    /** Only the journal lines of this account. */
    #[Url]
    public string $account = '';

    public function mount(Report $report): void
    {
        $this->report = $report;
    }

    public function updatedAccount(): void
    {
        $this->resetPage();
    }

    public function render(ReportTables $tables): View
    {
        $days = $this->report->isAboutNow() ? [today()->toImmutable(), today()->toImmutable()] : $this->chosenDays();
        $accountId = $this->report === Report::Journal && ctype_digit($this->account) && strlen($this->account) < 19 ? (int) $this->account : null;
        $table = $days === null ? null : $tables->make($this->report, $days[0], $days[1], $accountId);

        return view('livewire.reports.report-page', [
            'table' => $table,
            'accounts' => $this->report === Report::Journal ? ['' => __('filters.all')] + Account::query()->orderBy('code')->get()->mapWithKeys(fn (Account $account): array => [$account->id => $account->label()])->all() : [],
            'rows' => $table?->page($this->getPage(), $this->report === Report::TrialBalance ? 500 : 25),
        ])->title($this->report->label());
    }
}
