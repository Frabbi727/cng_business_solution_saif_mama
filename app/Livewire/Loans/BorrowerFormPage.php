<?php

namespace App\Livewire\Loans;

use App\Actions\Lending\SaveBorrower;
use App\Livewire\Concerns\ConfirmsActions;
use App\Livewire\Concerns\MapsFormErrors;
use App\Livewire\Concerns\OwnerOnly;
use App\Models\Borrower;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Locked;
use Livewire\Component;

class BorrowerFormPage extends Component
{
    use ConfirmsActions, MapsFormErrors, OwnerOnly;

    #[Locked]
    public int $borrowerId;

    /** @var array<string, ?string> */
    public array $form = ['name' => '', 'phone' => '', 'note' => ''];

    public function mount(Borrower $borrower): void
    {
        $this->borrowerId = $borrower->id;
        $this->form = $borrower->only(array_keys($this->form));
    }

    public function save(): void
    {
        $data = $this->withFormErrors(fn (): array => app(SaveBorrower::class)->validate($this->form));
        $this->askToConfirm(__('people.confirm_change', ['name' => $data['name']]), 'store', [$this->form]);
    }

    /**
     * @param  array<string, mixed>  $form
     */
    protected function store(array $form): void
    {
        $borrower = $this->withFormErrors(fn (): Borrower => app(SaveBorrower::class)->handle($form, $this->borrowerId));
        $this->savedAndOpen('loans.lent.borrowers.show', $borrower);
    }

    public function render(): View
    {
        $back = route('loans.lent.borrowers.show', $this->borrowerId);

        return view('livewire.loans.borrower-form-page', ['back' => $back])->title(__('loans.change_borrower'))->layoutData(['back' => $back]);
    }
}
