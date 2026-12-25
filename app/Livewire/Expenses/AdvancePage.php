<?php

namespace App\Livewire\Expenses;

use App\Actions\Expenses\GiveAdvance;
use App\Livewire\Concerns\HasAdvanceForm;
use App\Livewire\Concerns\OwnerOnly;
use App\Livewire\Concerns\SavesOnce;
use App\Models\Staff;
use App\Models\StaffAdvance;
use App\Services\DayCloseService;
use App\Support\Money;
use Illuminate\Contracts\View\View;
use Livewire\Component;

class AdvancePage extends Component
{
    use HasAdvanceForm, OwnerOnly, SavesOnce;

    /** @var array<string, mixed> */
    public array $form = [];

    public function mount(?string $staff = null): void
    {
        $this->startRequest();
        $staff ??= request()->query('staff');
        $this->form = ['staff_id' => is_string($staff) && ctype_digit($staff) ? $staff : '', 'amount' => '', 'date' => today()->toDateString(), 'lines' => $this->firstLine(), 'note' => ''];
    }

    public function save(): void
    {
        $data = $this->withFormErrors(fn (): array => app(GiveAdvance::class)->validate($this->form));

        $this->askToConfirm(implode(' ', array_filter([
            app(DayCloseService::class)->isClosed($data['date']) ? __('money.missed_before_count') : null,
            __('expenses.confirm_advance', ['name' => Staff::query()->whereKey($data['staff_id'])->value('name'), 'amount' => Money::format($data['amount'])]),
        ])), 'store', [$this->requestId, $this->form]);
    }

    /**
     * @param  array<string, mixed>  $form
     */
    protected function store(string $requestId, array $form, bool $acceptBelowZero = false): void
    {
        $advance = $this->saveOnce(fn (): StaffAdvance => app(GiveAdvance::class)->handle($requestId, $form, $acceptBelowZero), 'store', [$requestId, $form, true]);

        if ($advance !== null) {
            $this->redirectRoute('expenses.staff.show', $advance->staff_id, navigate: true);
        }
    }

    public function render(): View
    {
        return view('livewire.expenses.advance-page', ['staff' => $this->staffOptions(), 'accounts' => $this->moneyAccounts()])->title(__('expenses.give_advance'));
    }
}
