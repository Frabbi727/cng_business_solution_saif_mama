<?php

namespace App\Livewire\Loans;

use App\Actions\Loans\CloseLoan;
use App\Actions\Loans\DeleteLoan;
use App\Livewire\Concerns\ConfirmsActions;
use App\Livewire\Concerns\OwnerOnly;
use App\Models\Loan;
use App\Services\LoanCalculator;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * One loan: its installments, everything that happened on it, and what was agreed.
 */
class LoanPage extends Component
{
    use ConfirmsActions, OwnerOnly;

    #[Locked]
    public Loan $loan;

    public function askToClose(): void
    {
        $close = $this->loan->closed_at === null;
        $this->askToConfirm(__($close ? 'loans.confirm_close' : 'loans.confirm_open', ['name' => $this->loan->name]), 'close', [$close]);
    }

    protected function close(bool $close): void
    {
        app(CloseLoan::class)->handle($this->loan->id, $close);
        $this->loan->refresh();
    }

    public function askToDelete(): void
    {
        $this->askToConfirm(__('people.confirm_delete', ['name' => $this->loan->name]), 'delete');
    }

    protected function delete(): void
    {
        app(DeleteLoan::class)->handle($this->loan->id);
        $this->redirectRoute('loans.taken', navigate: true);
    }

    public function render(LoanCalculator $calculator): View
    {
        $entries = $this->loan->entries()->with(['paymentLines.moneyAccount', 'creator'])->orderByDesc('date')->orderByDesc('id')->get();

        return view('livewire.loans.loan-page', [
            'details' => $calculator->details($this->loan),
            'entries' => $entries,
            'olderPlans' => $this->loan->plans()->orderByDesc('id')->get()->skip(1),
            'hasStanding' => $entries->contains(fn ($entry): bool => ! $entry->isCancelled()),
        ])->title($this->loan->name)->layoutData(['heading' => __('menu.loans_taken'), 'back' => route('loans.taken')]);
    }
}
