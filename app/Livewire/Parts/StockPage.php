<?php

namespace App\Livewire\Parts;

use App\Actions\Parts\SavePart;
use App\Livewire\Concerns\ConfirmsActions;
use App\Livewire\Concerns\HasPartForm;
use App\Livewire\Concerns\MapsFormErrors;
use App\Livewire\Concerns\UsesFormDialog;
use App\Models\Part;
use App\Models\PartCategory;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

class StockPage extends Component
{
    use ConfirmsActions, HasPartForm, MapsFormErrors, WithPagination;
    use UsesFormDialog {
        openForm as private showForm;
    }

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

    public function openForm(): void
    {
        Gate::authorize('owner');
        $this->showForm();
    }

    public function save(): void
    {
        Gate::authorize('owner');
        $clean = $this->withFormErrors(fn (): array => app(SavePart::class)->validate($this->form));
        $this->askToConfirm(__('people.confirm_add', ['name' => $clean['name']]), 'store', [$this->form]);
    }

    /**
     * @param  array<string, mixed>  $form
     */
    protected function store(array $form): void
    {
        $this->withFormErrors(fn (): Part => app(SavePart::class)->handle($form));
        $this->closeForm();
        // Products are often added one after another, so the lists stay as chosen.
        $this->form = [...self::EMPTY_PART, 'category_id' => $form['category_id'], 'brand_id' => $form['brand_id'], 'unit_id' => $form['unit_id']];
        $this->notify(__('settings.saved'));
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
            'choices' => $isOwner && $this->isFormOpen ? $this->partChoices() : null,
        ])->title(__('menu.parts_stock'));
    }
}
