<?php

namespace App\Livewire\Expenses;

use App\Actions\People\SaveStaff;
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

    public function save(): void
    {
        $data = $this->withFormErrors(fn (): array => app(SaveStaff::class)->validate($this->form));
        $this->askToConfirm(__('people.confirm_change', ['name' => $data['name']]), 'store', [$this->form]);
    }

    /**
     * @param  array<string, mixed>  $form
     */
    protected function store(array $form): void
    {
        $this->staff = $this->withFormErrors(fn (): Staff => app(SaveStaff::class)->handle($form, $this->staff->id));
        $this->stop();
        $this->notify(__('settings.saved'));
    }

    protected function person(): Staff
    {
        return $this->staff;
    }

    protected function listRoute(): string
    {
        return 'expenses.staff';
    }

    protected function fields(): array
    {
        return ['name', 'phone'];
    }

    public function render(LedgerService $ledger, ReportService $reports): View
    {
        return view('livewire.expenses.staff-member-page', [
            'open' => $ledger->staffBalance($this->staff),
            'history' => $reports->partyHistory($this->staff),
        ])->title($this->staff->name);
    }
}
