<?php

namespace App\Livewire\Cng;

use App\Enums\ContractStatus;
use App\Enums\DatePreset;
use App\Livewire\Concerns\WithFilters;
use App\Models\Contract;
use App\Services\ContractCalculator;
use App\Support\Money;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Url;
use Livewire\Component;

class ContractsPage extends Component
{
    use WithFilters;

    #[Url]
    public string $search = '';

    #[Url]
    public string $status = 'active';

    public function mount(): void
    {
        if (request()->query('preset') === null) {
            // An old contract that is still open must not be missed.
            $this->preset = DatePreset::All->value;
        }
    }

    public function render(ContractCalculator $calculator): View
    {
        $status = ContractStatus::tryFrom($this->status);
        $contracts = Contract::query()->search($this->search)
            ->when($this->status === 'overdue', fn ($query) => $query->whereKey(array_keys($calculator->toCollect())))
            ->when($status, fn ($query) => $query->where('status', $status));
        $this->filterDates($contracts, 'date');
        $total = Gate::allows('owner') ? Money::sum(array_column($calculator->sums((clone $contracts)->pluck('id')->all()), 'due')) : null;
        $page = $this->page($contracts->with(['customer', 'unit.brand', 'unit.cngModel', 'unit.color']), 'date');

        return view('livewire.cng.contracts-page', [
            'contracts' => $page,
            'sums' => $calculator->sums($page->modelKeys()),
            'total' => $total,
            'overview' => Gate::allows('owner') ? $calculator->overview() : null,
            'statuses' => ['all' => __('filters.all'), 'overdue' => __('home.kisti_to_collect')] + collect(ContractStatus::cases())->mapWithKeys(fn (ContractStatus $status): array => [$status->value => $status->label()])->all(),
        ])->title(__('menu.cng_contracts'));
    }
}
