<?php

namespace App\Livewire\Settings;

use App\Actions\Lists\DeleteListItem;
use App\Actions\Lists\SaveListItem;
use App\Actions\Lists\ToggleListItem;
use App\Enums\BrandUse;
use App\Enums\ListType;
use App\Livewire\Concerns\ConfirmsActions;
use App\Livewire\Concerns\OwnerOnly;
use App\Models\Brand;
use App\Models\ListItem;
use App\Models\PartCategory;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Contracts\View\View;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

class ListsPage extends Component
{
    use ConfirmsActions, OwnerOnly, WithPagination;

    private const EMPTY_FORM = ['name' => '', 'parent_id' => '', 'used_for' => 'both'];

    #[Url]
    public string $tab = 'brands';

    #[Url]
    public string $search = '';

    #[Locked]
    public ?int $editingId = null;

    /** @var array{name: string, parent_id: int|string|null, used_for: string} */
    public array $form = self::EMPTY_FORM;

    public function updatedTab(): void
    {
        $this->search = '';
        $this->stopEditing();
        $this->resetPage();
    }

    public function updatedSearch(): void
    {
        $this->resetPage();
    }

    public function edit(int $id): void
    {
        $item = $this->find($id);
        $this->resetErrorBag();
        $this->editingId = $id;
        $this->form = [
            'name' => $item->name,
            'parent_id' => $this->list()->parentColumn() === null ? '' : ($item->{$this->list()->parentColumn()} ?? ''),
            'used_for' => $item instanceof Brand ? $item->used_for->value : 'both',
        ];
    }

    public function stopEditing(): void
    {
        $this->resetErrorBag();
        $this->editingId = null;
        $this->form = self::EMPTY_FORM;
    }

    public function save(): void
    {
        $this->validate(['form.name' => ['required', 'string', 'max:80']], attributes: ['form.name' => __('validation.attributes.name')]);

        $this->askToConfirm($this->editingId === null
            ? __('settings.confirm_add_item', ['name' => $this->form['name'], 'list' => $this->list()->label()])
            : __('settings.confirm_change_item', ['old' => $this->find($this->editingId)->name, 'name' => $this->form['name']]), 'store');
    }

    protected function store(): void
    {
        try {
            app(SaveListItem::class)->handle($this->list(), $this->form, $this->editingId);
        } catch (ValidationException $exception) {
            throw ValidationException::withMessages(
                collect($exception->errors())->mapWithKeys(fn (array $messages, string $field): array => ["form.{$field}" => $messages])->all(),
            );
        }

        $parent = $this->editingId === null ? $this->form['parent_id'] : '';
        $this->stopEditing();
        $this->form['parent_id'] = $parent;
        $this->notify(__('settings.saved'));
    }

    public function askToToggle(int $id): void
    {
        $item = $this->find($id);
        $this->askToConfirm(__($item->is_active ? 'settings.confirm_switch_off' : 'settings.confirm_switch_on', ['name' => $item->name]), 'toggle', [$id]);
    }

    protected function toggle(int $id): void
    {
        app(ToggleListItem::class)->handle($this->list(), $id);
        $this->notify(__('settings.saved'));
    }

    public function askToDelete(int $id): void
    {
        $this->askToConfirm(__('settings.confirm_delete', ['name' => $this->find($id)->name]), 'delete', [$id]);
    }

    protected function delete(int $id): void
    {
        app(DeleteListItem::class)->handle($this->list(), $id);

        if ($this->editingId === $id) {
            $this->stopEditing();
        }

        $this->notify(__('settings.deleted'));
    }

    /**
     * The open list. A wrong name in the address opens the first one.
     */
    private function list(): ListType
    {
        return ListType::tryFrom($this->tab) ?? ListType::Brands;
    }

    private function find(int $id): ListItem
    {
        return $this->list()->model()::query()->findOrFail($id);
    }

    /**
     * @return LengthAwarePaginator<int, ListItem>
     */
    private function items(): LengthAwarePaginator
    {
        $table = (new ($this->list()->model()))->getTable();
        $query = $this->list()->model()::query()->select("{$table}.*");

        if ($this->list()->parentColumn() !== null) {
            $parentTable = $this->list() === ListType::CngModels ? 'brands' : 'part_categories';
            $query->with('parent')
                ->leftJoin("{$parentTable} as parents", 'parents.id', '=', "{$table}.{$this->list()->parentColumn()}")
                ->orderByRaw("coalesce(parents.name, {$table}.name)")
                ->orderByRaw('parents.id is not null');
        }

        if (trim($this->search) !== '') {
            $query->whereLike("{$table}.name", '%'.addcslashes(trim($this->search), '%_\\').'%');
        }

        return $query->orderBy("{$table}.name")->orderBy("{$table}.id")->paginate(25);
    }

    /**
     * @return array<int|string, string>|null
     */
    private function parentOptions(): ?array
    {
        return match ($this->list()) {
            ListType::CngModels => ['' => __('settings.choose')] + Brand::active()->whereIn('used_for', [BrandUse::Cng, BrandUse::Both])->orderBy('name')->pluck('name', 'id')->all(),
            ListType::PartCategories => ['' => __('settings.main_category')] + PartCategory::active()->whereNull('parent_id')->orderBy('name')->pluck('name', 'id')->all(),
            default => null,
        };
    }

    public function render(): View
    {
        return view('livewire.settings.lists-page', [
            'list' => $this->list(),
            'items' => $this->items(),
            'parentOptions' => $this->editingId === null ? $this->parentOptions() : null,
            'brandUses' => collect(BrandUse::cases())->mapWithKeys(fn (BrandUse $use): array => [$use->value => $use->label()])->all(),
        ])->title(__('menu.settings_lists'));
    }
}
