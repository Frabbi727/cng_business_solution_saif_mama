<?php

namespace App\Livewire\Settings;

use App\Actions\Lists\SaveListItem;
use App\Enums\BrandUse;
use App\Enums\ListType;
use App\Enums\ProductKind;
use App\Livewire\Concerns\ConfirmsActions;
use App\Livewire\Concerns\MapsFormErrors;
use App\Livewire\Concerns\OwnerOnly;
use App\Models\Brand;
use App\Models\ListItem;
use App\Models\PartCategory;
use App\Models\ShopSetting;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * Add an item to one of the lists, or change one.
 */
class ListItemFormPage extends Component
{
    use ConfirmsActions, MapsFormErrors, OwnerOnly;

    private const EMPTY_FORM = ['name' => '', 'parent_id' => '', 'used_for' => 'both', 'kind' => 'mobil'];

    #[Locked]
    public ListType $list;

    #[Locked]
    public ?int $itemId = null;

    /** @var array{name: string, parent_id: int|string|null, used_for: string, kind: string} */
    public array $form = self::EMPTY_FORM;

    public function mount(ListType $list, ?int $item = null): void
    {
        $this->list = $list;

        if ($item === null) {
            return;
        }

        $record = $this->find($item);
        $this->itemId = $record->id;
        $this->form = [
            'name' => $record->name,
            'parent_id' => $this->list->parentColumn() === null ? '' : ($record->{$this->list->parentColumn()} ?? ''),
            'used_for' => $record instanceof Brand ? $record->used_for->value : 'both',
            // Left empty when it is not asked, so it stays as it is.
            'kind' => $record instanceof PartCategory && $this->asksKind($record->parent_id) ? $record->kind->value : '',
        ];
    }

    public function save(bool $addsAnother = false): void
    {
        $this->validate(['form.name' => ['required', 'string', 'max:80']], attributes: ['form.name' => __('validation.attributes.name')]);

        $this->askToConfirm($this->itemId === null
            ? __('settings.confirm_add_item', ['name' => $this->form['name'], 'list' => $this->list->label()])
            : __('settings.confirm_change_item', ['old' => $this->find($this->itemId)->name, 'name' => $this->form['name']]), 'store', [$this->form, $addsAnother]);
    }

    public function saveAndAddAnother(): void
    {
        $this->save(true);
    }

    /**
     * @param  array{name: string, parent_id: int|string|null, used_for: string, kind: string}  $form
     */
    protected function store(array $form, bool $addsAnother): void
    {
        $this->withFormErrors(fn (): ListItem => app(SaveListItem::class)->handle($this->list, $form, $this->itemId));

        if (! $addsAnother) {
            $this->savedAndOpen('settings.lists', ['tab' => $this->list->value]);

            return;
        }

        $this->form = [...self::EMPTY_FORM, 'parent_id' => $form['parent_id']];
        $this->notify(__('settings.saved'));
    }

    private function find(int $id): ListItem
    {
        return $this->list->model()::query()->findOrFail($id);
    }

    /**
     * Only a main category has a kind, and there is only one kind while the shop sells no spare parts.
     */
    private function asksKind(mixed $parentId): bool
    {
        return $this->list === ListType::PartCategories && in_array($parentId, [null, ''], true) && ShopSetting::current()->sells_spare_parts;
    }

    /**
     * @return array<int|string, string>|null
     */
    private function parentOptions(): ?array
    {
        return match ($this->list) {
            ListType::CngModels => ['' => __('settings.choose')] + Brand::active()->whereIn('used_for', [BrandUse::Cng, BrandUse::Both])->orderBy('name')->pluck('name', 'id')->all(),
            ListType::PartCategories => ['' => __('settings.main_category')] + PartCategory::active()->whereNull('parent_id')->orderBy('name')->pluck('name', 'id')->all(),
            default => null,
        };
    }

    public function render(): View
    {
        $back = route('settings.lists', ['tab' => $this->list->value]);

        return view('livewire.settings.list-item-form-page', [
            'back' => $back,
            'parentOptions' => $this->itemId === null ? $this->parentOptions() : null,
            'kinds' => $this->asksKind($this->form['parent_id'] ?? null) ? collect(ProductKind::cases())->mapWithKeys(fn (ProductKind $kind): array => [$kind->value => $kind->label()])->all() : null,
            'brandUses' => collect(BrandUse::cases())->mapWithKeys(fn (BrandUse $use): array => [$use->value => $use->label()])->all(),
        ])->title(__($this->itemId === null ? 'settings.add_item' : 'settings.change_item').': '.$this->list->label())->layoutData(['back' => $back]);
    }
}
