<?php

namespace App\Livewire\Loans;

use App\Enums\LoanState;
use App\Livewire\Concerns\OwnerOnly;
use App\Services\LoanCalculator;
use App\Support\Money;
use Illuminate\Contracts\View\View;
use Livewire\Component;

/**
 * Every loan the shop took: what is owed, and which one must be paid first.
 */
class LoansPage extends Component
{
    use OwnerOnly;

    public function render(LoanCalculator $calculator): View
    {
        $all = $calculator->all();
        [$completed, $open] = $all->partition(fn (array $row): bool => $row['details']['state'] === LoanState::Completed);

        return view('livewire.loans.loans-page', [
            'open' => $open->values(),
            'completed' => $completed->values(),
            'next' => $open->first(fn (array $row): bool => $row['details']['next'] !== null),
            'totals' => collect(['owed', 'monthly', 'overdue'])->mapWithKeys(fn (string $key): array => [$key => Money::sum($all->pluck('details.'.$key))])->all(),
        ])->title(__('menu.loans_taken'));
    }
}
