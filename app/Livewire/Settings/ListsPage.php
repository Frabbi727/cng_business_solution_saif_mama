<?php

namespace App\Livewire\Settings;

use App\Actions\Lists\DeleteListItem;
use App\Actions\Lists\ToggleListItem;
use App\Enums\ListType;
use App\Livewire\Concerns\ConfirmsActions;
use App\Livewire\Concerns\OwnerOnly;
use App\Models\ListItem;
use App\Support\BanglaText;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

class ListsPage extends Component
{
    use ConfirmsActions, OwnerOnly, WithPagination;

    #[Url]
    public string $tab = 'brands';

    #[Url]
    public string $search = '';

    public function updatedTab(): void
    {
        $this->search = '';
        $this->cancelConfirmation();
        $this->resetErrorBag();
        $this->resetPage();
    }

    public function updatedSearch(): void
    {
        $this->resetPage();
    }

    public function askToToggle(int $id): void
    {
        $item = $this->find($id);
        $this->askToConfirm(__($item->is_active ? 'settings.confirm_switch_off' : 'settings.confirm_switch_on', ['name' => $item->name]), 'toggle', [$this->list()->value, $id, ! $item->is_active]);
    }

    protected function toggle(string $list, int $id, bool $active): void
    {
        app(ToggleListItem::class)->handle(ListType::from($list), $id, $active);
        $this->notify(__('settings.saved'));
    }

    public function askToDelete(int $id): void
    {
        $this->askToConfirm(__('settings.confirm_delete', ['name' => $this->find($id)->name]), 'delete', [$this->list()->value, $id]);
    }

    protected function delete(string $list, int $id): void
    {
        app(DeleteListItem::class)->handle(ListType::from($list), $id);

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
            $query->whereLike("{$table}.name", '%'.addcslashes(BanglaText::normalize(trim($this->search)), '%_\\').'%');
        }

        return $query->orderBy("{$table}.name")->orderBy("{$table}.id")->paginate(25);
    }

    public function render(): View
    {
        return view('livewire.settings.lists-page', [
            'list' => $this->list(),
            'items' => $this->items(),
        ])->title(__('menu.settings_lists'));
    }
}
