<?php

namespace App\Livewire\Expenses;

use App\Enums\Division;
use App\Livewire\Concerns\OwnerOnly;
use App\Livewire\Concerns\WithFilters;
use App\Models\Expense;
use App\Models\ExpenseCategory;
use App\Services\ExpenseCalculator;
use App\Support\Money;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Url;
use Livewire\Component;

class ExpensesPage extends Component
{
    use OwnerOnly, WithFilters;

    #[Url]
    public string $categoryId = '';

    #[Url]
    public string $division = '';

    public function render(ExpenseCalculator $calculator): View
    {
        $expenses = Expense::query()->standing()
            ->when(ctype_digit($this->categoryId) && strlen($this->categoryId) < 19, fn ($query) => $query->where('expense_category_id', (int) $this->categoryId))
            ->when(Division::tryFrom($this->division), fn ($query, Division $division) => $query->where('division', $division));
        $this->filterDates($expenses, 'date');
        $total = Money::add((string) (clone $expenses)->selectRaw('coalesce(sum(amount), 0)::text as total')->value('total'), '0');
        $page = $this->page($expenses->with(['category', 'staff']), 'date');

        return view('livewire.expenses.expenses-page', [
            'expenses' => $page,
            'dues' => $calculator->dues($page->modelKeys()),
            'total' => $total,
            'categories' => ['' => __('filters.all')] + ExpenseCategory::query()->orderBy('name')->pluck('name', 'id')->all(),
            'divisions' => ['' => __('filters.all')] + Division::options(),
        ])->title(__('menu.expenses_list'));
    }
}
