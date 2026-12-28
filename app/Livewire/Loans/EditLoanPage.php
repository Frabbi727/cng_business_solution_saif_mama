<?php

namespace App\Livewire\Loans;

use App\Actions\Loans\SaveLoan;
use App\Livewire\Concerns\ConfirmsActions;
use App\Livewire\Concerns\MapsFormErrors;
use App\Livewire\Concerns\OwnerOnly;
use App\Models\Loan;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Locked;
use Livewire\Component;

class EditLoanPage extends Component
{
    use ConfirmsActions, MapsFormErrors, OwnerOnly;

    #[Locked]
    public Loan $loan;

    /** @var array<string, ?string> */
    public array $form = [];

    public function mount(Loan $loan): void
    {
        $this->loan = $loan;
        $this->form = [
            ...array_map(strval(...), $loan->only(['name', 'lender', 'approved_amount', 'interest_rate', 'reference', 'note'])),
            'kind' => $loan->kind->value, 'date' => $loan->date->toDateString(), 'end_date' => (string) $loan->end_date?->toDateString(),
        ];
    }

    public function save(): void
    {
        $data = $this->withFormErrors(fn (): array => app(SaveLoan::class)->validate($this->loan, $this->form));
        $this->askToConfirm(__('people.confirm_change', ['name' => $data['name']]), 'store', [$this->form]);
    }

    /**
     * @param  array<string, mixed>  $form
     */
    protected function store(array $form): void
    {
        $this->withFormErrors(fn (): Loan => app(SaveLoan::class)->handle($form, $this->loan->id));
        $this->savedAndOpen('loans.taken.show', $this->loan->id);
    }

    public function render(): View
    {
        $back = route('loans.taken.show', $this->loan);

        return view('livewire.loans.edit-loan-page', ['back' => $back])->title(__('loans.change_loan'))->layoutData(['back' => $back]);
    }
}
