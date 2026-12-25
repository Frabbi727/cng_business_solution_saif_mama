<?php

namespace App\Models;

use App\Enums\ProductKind;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A category, or a sub-category when it has a parent. One level only.
 */
class PartCategory extends ListItem
{
    protected static function booted(): void
    {
        static::creating(function (self $category): void {
            if ($category->parent_id === null) {
                $category->kind ??= ProductKind::Mobil;
            }
        });
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [...parent::casts(), 'kind' => ProductKind::class];
    }

    /**
     * A sub-category follows its main category.
     */
    public function kind(): ProductKind
    {
        return $this->kind ?? $this->parent->kind;
    }

    /**
     * @param  Builder<static>  $query
     */
    #[Scope]
    protected function ofKind(Builder $query, ProductKind $kind): void
    {
        $query->where(fn (Builder $query) => $query->where('kind', $kind)->orWhereHas('parent', fn (Builder $parent) => $parent->where('kind', $kind)));
    }

    /**
     * @return BelongsTo<PartCategory, $this>
     */
    public function parent(): BelongsTo
    {
        return $this->belongsTo(self::class, 'parent_id');
    }

    /**
     * For a filter: all of them, or one.
     *
     * @return array<int|string, string>
     */
    public static function filterChoices(?ProductKind $kind = null): array
    {
        return ['' => __('filters.all')] + self::query()->with('parent')->when($kind !== null, fn (Builder $query) => $query->ofKind($kind))->get()
            ->mapWithKeys(fn (self $category): array => [$category->id => $category->fullName()])->sort()->all();
    }

    /**
     * With its main category in front, when it has one.
     */
    public function fullName(): string
    {
        return $this->parent === null ? $this->name : "{$this->parent->name}: {$this->name}";
    }
}
