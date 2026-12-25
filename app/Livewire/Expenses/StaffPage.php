<?php

namespace App\Livewire\Expenses;

use App\Livewire\Concerns\OwnerOnly;
use App\Models\Staff;
use App\Services\LedgerService;
use Illuminate\Contracts\View\View;
use Livewire\Component;
use Livewire\WithPagination;

class StaffPage extends Component
{
    use OwnerOnly, WithPagination;

    public function render(LedgerService $ledger): View
    {
        $staff = Staff::query()->orderByDesc('is_active')->orderBy('name')->orderBy('id')->paginate(25);

        return view('livewire.expenses.staff-page', ['staff' => $staff, 'balances' => $ledger->staffBalances($staff->modelKeys())])->title(__('menu.expenses_staff'));
    }
}
