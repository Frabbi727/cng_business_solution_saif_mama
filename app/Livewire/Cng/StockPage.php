<?php

namespace App\Livewire\Cng;

use App\Enums\BrandUse;
use App\Enums\UnitStatus;
use App\Models\Brand;
use App\Models\CngUnit;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

class StockPage extends Component
{
    use WithPagination;

    #[Url]
    public string $search = '';

    #[Url]
    public string $status = 'in_stock';

    #[Url]
    public string $brandId = '';

    public function updated(string $property): void
    {
        if (! str_starts_with($property, 'paginators')) {
            $this->resetPage();
        }
    }

    public function render(): View
    {
        $units = CngUnit::query()->search($this->search)
            ->where('status', (UnitStatus::tryFrom($this->status) ?? UnitStatus::InStock)->value)
            ->when(ctype_digit($this->brandId), fn ($query) => $query->where('brand_id', $this->brandId));

        return view('livewire.cng.stock-page', [
            'total' => Gate::allows('owner') ? (string) ((clone $units)->selectRaw('coalesce(sum(total_cost), 0)::text as total')->value('total')) : null,
            'units' => $units->with(['brand', 'cngModel', 'color'])->orderByDesc('id')->paginate(25),
            'brands' => ['' => __('filters.all')] + Brand::query()->whereIn('used_for', [BrandUse::Cng, BrandUse::Both])->orderBy('name')->pluck('name', 'id')->all(),
            'statuses' => collect(UnitStatus::cases())->mapWithKeys(fn (UnitStatus $status): array => [$status->value => $status->label()])->all(),
        ])->title(__('menu.cng_stock'));
    }
}
