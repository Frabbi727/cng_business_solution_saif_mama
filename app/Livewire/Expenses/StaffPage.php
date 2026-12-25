<?php

namespace App\Livewire\Expenses;

use App\Actions\People\SaveStaff;
use App\Livewire\Concerns\ConfirmsActions;
use App\Livewire\Concerns\MapsFormErrors;
use App\Livewire\Concerns\OwnerOnly;
use App\Livewire\Concerns\UsesFormDialog;
use App\Models\Staff;
use App\Services\LedgerService;
use Illuminate\Contracts\View\View;
use Livewire\Component;
use Livewire\WithPagination;

class StaffPage extends Component
{
    use ConfirmsActions, MapsFormErrors, OwnerOnly, UsesFormDialog, WithPagination;

    /** @var array<string, ?string> */
    public array $form = ['name' => '', 'phone' => ''];

    public function save(): void
    {
        $data = $this->withFormErrors(fn (): array => app(SaveStaff::class)->validate($this->form));
        $this->askToConfirm(__('people.confirm_add', ['name' => $data['name']]), 'store', [$this->form]);
    }

    /**
     * @param  array<string, mixed>  $form
     */
    protected function store(array $form): void
    {
        $this->withFormErrors(fn (): Staff => app(SaveStaff::class)->handle($form));
        $this->closeForm();
        $this->notify(__('settings.saved'));
    }

    public function render(LedgerService $ledger): View
    {
        $staff = Staff::query()->orderByDesc('is_active')->orderBy('name')->orderBy('id')->paginate(25);

        return view('livewire.expenses.staff-page', ['staff' => $staff, 'balances' => $ledger->staffBalances($staff->modelKeys())])->title(__('menu.expenses_staff'));
    }
}
