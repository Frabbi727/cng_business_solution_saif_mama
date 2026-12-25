<?php

namespace App\Livewire\Parts;

use App\Livewire\Concerns\WithFilters;
use App\Models\PartSale;
use App\Services\PartSaleCalculator;
use App\Support\Money;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Url;
use Livewire\Component;

class SalesPage extends Component
{
    use WithFilters;

    #[Url]
    public string $search = '';

    /** all, baki or deleted */
    #[Url]
    public string $show = 'all';

    public function render(PartSaleCalculator $calculator): View
    {
        $isOwner = Gate::allows('owner');
        $sales = PartSale::query()->search($this->search)
            ->when($this->show === 'deleted' && $isOwner, fn ($query) => $query->whereNotNull('cancelled_at'), fn ($query) => $query->standing())
            ->when($this->show === 'baki', fn ($query) => $query->whereKey($calculator->openIds()));
        $this->filterDates($sales, 'date');
        $totals = $isOwner ? [
            'sales' => Money::add((string) (clone $sales)->selectRaw('coalesce(sum(total), 0)::text as total')->value('total'), '0'),
            'baki' => Money::sum(array_column($calculator->sums((clone $sales)->pluck('id')->all()), 'due')),
        ] : null;
        $page = $this->page($sales->with('customer'), 'date');

        return view('livewire.parts.sales-page', [
            'sales' => $page,
            'sums' => $calculator->sums($page->modelKeys()),
            'totals' => $totals,
            'choices' => ['all' => __('filters.all'), 'baki' => __('parts.with_baki')] + ($isOwner ? ['deleted' => __('parts.deleted')] : []),
        ])->title(__('menu.parts_sales'));
    }
}
