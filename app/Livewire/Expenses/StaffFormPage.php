<?php

namespace App\Livewire\Expenses;

use App\Actions\People\SaveStaff;
use App\Livewire\Concerns\ConfirmsActions;
use App\Livewire\Concerns\MapsFormErrors;
use App\Livewire\Concerns\OwnerOnly;
use App\Models\Staff;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * Add a member of staff, or change one.
 */
class StaffFormPage extends Component
{
    use ConfirmsActions, MapsFormErrors, OwnerOnly;

    #[Locked]
    public ?int $staffId = null;

    /** @var array<string, ?string> */
    public array $form = ['name' => '', 'phone' => ''];

    public function mount(?Staff $staff = null): void
    {
        if ($staff?->exists) {
            $this->staffId = $staff->id;
            $this->form = $staff->only(array_keys($this->form));
        }
    }

    public function save(): void
    {
        $data = $this->withFormErrors(fn (): array => app(SaveStaff::class)->validate($this->form));
        $this->askToConfirm(__($this->staffId === null ? 'people.confirm_add' : 'people.confirm_change', ['name' => $data['name']]), 'store', [$this->form]);
    }

    /**
     * @param  array<string, mixed>  $form
     */
    protected function store(array $form): void
    {
        $staff = $this->withFormErrors(fn (): Staff => app(SaveStaff::class)->handle($form, $this->staffId));
        $this->savedAndOpen('expenses.staff.show', $staff);
    }

    public function render(): View
    {
        $back = $this->staffId === null ? route('expenses.staff') : route('expenses.staff.show', $this->staffId);

        return view('livewire.expenses.staff-form-page', [
            'back' => $back,
        ])->title(__($this->staffId === null ? 'expenses.add_staff' : 'expenses.change_staff'))->layoutData(['back' => $back]);
    }
}
