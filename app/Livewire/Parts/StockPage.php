<?php

namespace App\Livewire\Parts;

use App\Models\Part;
use App\Models\PartCategory;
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
    public string $categoryId = '';

    /** all, low or off */
    #[Url]
    public string $show = 'all';

    public function updated(string $property): void
    {
        if (in_array($property, ['search', 'categoryId', 'show'], true)) {
            $this->resetPage();
        }
    }

    public function render(): View
    {
        $isOwner = Gate::allows('owner');
        $parts = Part::query()->search($this->search)->where('is_active', $this->show !== 'off')
            ->when($this->show === 'low', fn ($query) => $query->low())
            ->when(ctype_digit($this->categoryId) && strlen($this->categoryId) < 19, fn ($query) => $query->whereHas('category',
                fn ($category) => $category->where(fn ($category) => $category->whereKey($this->categoryId)->orWhere('parent_id', $this->categoryId))));

        return view('livewire.parts.stock-page', [
            'total' => $isOwner ? (string) (clone $parts)->selectRaw('coalesce(sum(stock_value), 0)::text as total')->value('total') : null,
            'parts' => $parts->with(['brand', 'unit', 'category.parent'])->orderByRaw('qty_on_hand <= min_stock desc')->orderBy('name')->orderBy('id')->paginate(25),
            'filterCategories' => ['' => __('filters.all')] + PartCategory::query()->with('parent')->get()
                ->mapWithKeys(fn (PartCategory $category): array => [$category->id => $category->fullName()])->sort()->all(),
        ])->title(__('menu.parts_stock'));
    }
}
