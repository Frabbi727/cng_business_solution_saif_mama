<?php

namespace App\Livewire\Loans;

use App\Enums\LendingState;
use App\Livewire\Concerns\OwnerOnly;
use App\Models\Borrower;
use App\Models\Lending;
use App\Services\LendingCalculator;
use App\Support\Money;
use Illuminate\Contracts\View\View;
use Illuminate\Pagination\LengthAwarePaginator;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

/**
 * Everyone money was lent to: who must pay back first, and how much is still out.
 */
class LentPage extends Component
{
    use OwnerOnly, WithPagination;

    private const PER_PAGE = 25;

    #[Url]
    public string $search = '';

    public function updatedSearch(): void
    {
        $this->resetPage();
    }

    public function render(LendingCalculator $calculator): View
    {
        $lendings = Lending::query()->standing()->orderBy('id')->get();
        $sums = $calculator->sums($lendings->modelKeys());
        $byBorrower = $lendings->groupBy('borrower_id');

        // Overdue first, then what is expected soonest, then money without a date, then all who paid back.
        $rows = Borrower::query()->search($this->search)->orderBy('name')->orderBy('id')->get()->map(function (Borrower $borrower) use ($byBorrower, $sums, $calculator): array {
            $own = $byBorrower->get($borrower->id, collect());
            $open = $own->filter(fn (Lending $lending): bool => ! Money::isZero($sums[$lending->id]['left']));
            $totals = $calculator->totals($own, $sums);

            return [
                'borrower' => $borrower, 'open' => $open->count(), 'totals' => $totals,
                'due' => $open->pluck('return_date')->filter()->min(),
                'state' => match (true) {
                    $own->isEmpty() => null,
                    ! Money::isZero($totals['overdue']) => LendingState::Overdue,
                    $open->isEmpty() => LendingState::Returned,
                    default => LendingState::Out,
                },
            ];
        })->sortBy(fn (array $row): string => match (true) {
            $row['open'] === 0 => '9',
            $row['due'] === null => '5',
            default => '1'.$row['due']->toDateString(),
        })->values();

        return view('livewire.loans.lent-page', [
            'totals' => $calculator->totals($lendings, $sums),
            'rows' => new LengthAwarePaginator($rows->forPage($this->getPage(), self::PER_PAGE), $rows->count(), self::PER_PAGE, $this->getPage()),
        ])->title(__('menu.loans_lent'));
    }
}
