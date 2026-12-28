<?php

namespace App\Livewire\Loans;

use App\Actions\People\DeletePerson;
use App\Livewire\Concerns\ConfirmsActions;
use App\Livewire\Concerns\OwnerOnly;
use App\Models\Borrower;
use App\Models\Lending;
use App\Models\LendingCollection;
use App\Services\LendingCalculator;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * One borrower: every lending and all money that came back. Deleted entries stay, marked as deleted.
 */
class BorrowerPage extends Component
{
    use ConfirmsActions, OwnerOnly;

    #[Locked]
    public Borrower $borrower;

    public function askToDelete(): void
    {
        $this->askToConfirm(__('people.confirm_delete', ['name' => $this->borrower->name]), 'delete');
    }

    protected function delete(): void
    {
        app(DeletePerson::class)->handle($this->borrower);
        $this->redirectRoute('loans.lent', navigate: true);
    }

    public function render(LendingCalculator $calculator): View
    {
        $lendings = Lending::query()->where('borrower_id', $this->borrower->id)->with(['paymentLines.moneyAccount', 'creator'])->orderByDesc('date')->orderByDesc('id')->get();
        $standing = $lendings->reject(fn (Lending $lending): bool => $lending->isCancelled());
        $sums = $calculator->sums($lendings->modelKeys());

        return view('livewire.loans.borrower-page', [
            'lendings' => $lendings,
            'sums' => $sums,
            'states' => $standing->mapWithKeys(fn (Lending $lending): array => [$lending->id => $calculator->state($lending, $sums[$lending->id])]),
            'totals' => $calculator->totals($standing, $sums),
            'payments' => LendingCollection::query()->whereIn('lending_id', $lendings->modelKeys())->with(['lending', 'paymentLines.moneyAccount', 'creator'])->orderByDesc('date')->orderByDesc('id')->get(),
        ])->title($this->borrower->name)->layoutData(['heading' => __('menu.loans_lent'), 'back' => route('loans.lent')]);
    }
}
