<?php

namespace App\Livewire\Expenses;

use App\Livewire\Concerns\EditsPerson;
use App\Livewire\Concerns\OwnerOnly;
use App\Models\Staff;
use App\Services\LedgerService;
use App\Services\ReportService;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Livewire\WithPagination;

class StaffMemberPage extends Component
{
    use EditsPerson, OwnerOnly, WithPagination;

    #[Locked]
    public Staff $staff;

    protected function person(): Staff
    {
        return $this->staff;
    }

    protected function listRoute(): string
    {
        return 'expenses.staff';
    }

    public function render(LedgerService $ledger, ReportService $reports): View
    {
        return view('livewire.expenses.staff-member-page', [
            'open' => $ledger->staffBalance($this->staff),
            'history' => $reports->partyHistory($this->staff),
        ])->title($this->staff->name)->layoutData(['heading' => __('menu.expenses_staff'), 'back' => route('expenses.staff')]);
    }
}
