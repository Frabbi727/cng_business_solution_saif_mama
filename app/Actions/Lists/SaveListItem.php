<?php

namespace App\Actions\Lists;

use App\Enums\BrandUse;
use App\Enums\ListType;
use App\Enums\LogAction;
use App\Models\Brand;
use App\Models\ListItem;
use App\Models\PartCategory;
use App\Services\ActivityLogger;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Normalizer;

class SaveListItem
{
    public function __construct(private ActivityLogger $logger) {}

    /**
     * Add an item, or change the one with the given id. An item cannot move to another parent.
     *
     * @param  array{name: string, parent_id?: int|string|null, used_for?: string|null}  $data
     */
    public function handle(ListType $list, array $data, ?int $id = null): ListItem
    {
        Gate::authorize('owner');

        $data['name'] = $this->cleanName($data['name'] ?? '');
        $data['parent_id'] = ($data['parent_id'] ?? null) ?: null;

        Validator::make($data, [
            'name' => ['required', 'string', 'max:80'],
            'used_for' => $list === ListType::Brands ? ['required', Rule::enum(BrandUse::class)] : ['nullable'],
        ])->validate();

        try {
            return DB::transaction(fn (): ListItem => $id === null
                ? $this->create($list, $data)
                : $this->update($list, $data, $id));
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['name' => __('validation.unique', ['attribute' => __('validation.attributes.name')])]);
        }
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function create(ListType $list, array $data): ListItem
    {
        $attributes = ['name' => $data['name'], 'is_active' => true];

        if ($list === ListType::Brands) {
            $attributes['used_for'] = $data['used_for'];
        }

        $parent = $this->findParent($list, $data['parent_id']);

        if ($list->parentColumn() !== null) {
            $attributes[$list->parentColumn()] = $parent?->id;
        }

        $item = $list->model()::query()->create($attributes);

        $this->logger->record(LogAction::Created, $item, 'log.list.created', $this->describe($list, $item), [], array_filter([
            'name' => $item->name,
            'used_for' => $data['used_for'] ?? null,
            'parent' => $parent?->name,
        ]));

        return $item;
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function update(ListType $list, array $data, int $id): ListItem
    {
        $item = $list->model()::query()->lockForUpdate()->findOrFail($id);
        $before = $item->attributesToArray();
        $item->name = $data['name'];

        if ($item instanceof Brand) {
            $item->used_for = BrandUse::from($data['used_for']);

            if ($item->used_for === BrandUse::Parts && $item->cngModels()->exists()) {
                throw ValidationException::withMessages(['used_for' => __('settings.brand_has_models')]);
            }
        }

        $changed = array_keys($item->getDirty());

        if ($changed !== []) {
            $item->save();
            $this->logger->record(
                LogAction::Updated,
                $item,
                'log.list.updated',
                $this->describe($list, $item),
                Arr::only($before, $changed),
                Arr::only($item->attributesToArray(), $changed),
            );
        }

        return $item;
    }

    private function findParent(ListType $list, int|string|null $parentId): ?ListItem
    {
        $parent = match ($list) {
            ListType::CngModels => Brand::query()->whereIn('used_for', [BrandUse::Cng, BrandUse::Both])->lockForUpdate()->find($parentId),
            ListType::PartCategories => $parentId === null ? null : PartCategory::query()->whereNull('parent_id')->lockForUpdate()->find($parentId),
            default => null,
        };

        $isMissing = $parent === null && ($list === ListType::CngModels || ($list === ListType::PartCategories && $parentId !== null));

        if ($isMissing) {
            throw ValidationException::withMessages(['parent_id' => __($list === ListType::CngModels ? 'settings.choose_cng_brand' : 'settings.choose_main_category')]);
        }

        return $parent;
    }

    /**
     * Bangla letters such as য় can be typed as one or two characters, so keep one form.
     */
    private function cleanName(string $name): string
    {
        return Str::squish(Normalizer::normalize($name, Normalizer::FORM_C) ?: $name);
    }

    /**
     * @return array{list: string, name: string}
     */
    private function describe(ListType $list, ListItem $item): array
    {
        return ['list' => 'trans:'.$list->labelKey(), 'name' => $item->name];
    }
}
