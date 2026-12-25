<?php

namespace App\Livewire\Concerns;

use App\Enums\BrandUse;
use App\Models\Brand;
use App\Models\CngColor;
use App\Models\CngModel;
use App\Support\Money;
use App\Support\Typed;

/**
 * The boxes of a CNG purchase, for a new one and for correcting one.
 */
trait HasPurchaseForm
{
    use BuysFromSupplier;

    public function removeUnit(int $index): void
    {
        $units = (array) ($this->form['units'] ?? []);

        if (count($units) > 1) {
            unset($units[$index]);
            $this->form['units'] = array_values($units);
        }
    }

    /**
     * What each CNG costs in all, carrying and decoration together, and what stays unpaid, from what is typed so far.
     *
     * @return array{costs: list<string>, extra: string, dena: string}
     */
    private function typedTotals(): array
    {
        $amount = fn (mixed $typed): string => Money::parseOrZero(Typed::text($typed)) ?? '0.00';
        $units = array_values(array_filter((array) ($this->form['units'] ?? []), is_array(...)));
        $sum = fn (array $unit, string ...$fields): string => Money::sum(array_map(fn (string $field): string => $amount($unit[$field] ?? null), $fields));

        return [
            'costs' => array_map(fn (array $unit): string => $sum($unit, 'price', 'carrying', 'decoration'), $units),
            'extra' => Money::sum(array_map(fn (array $unit): string => $sum($unit, 'carrying', 'decoration'), $units)),
            'dena' => Money::sub(Money::sum(array_map(fn (array $unit): string => $sum($unit, 'price'), $units)), $amount($this->form['paid_now'] ?? null)),
        ];
    }

    /**
     * The choices in the form. Items switched off are shown only where they are already used.
     *
     * @return array<string, mixed>
     */
    private function purchaseOptions(): array
    {
        $used = fn (string $field): array => array_filter(array_map(fn (mixed $unit): string => is_array($unit) ? Typed::text($unit[$field] ?? null) : '', (array) ($this->filledWith['units'] ?? [])), ctype_digit(...));
        $offered = fn ($query, array $ids) => $query->where(fn ($query) => $query->where('is_active', true)->orWhereIn('id', $ids))->orderBy('name');
        $choose = ['' => __('common.choose')];

        return [
            'suppliers' => $this->supplierChoices(),
            'brands' => $choose + $offered(Brand::query()->whereIn('used_for', [BrandUse::Cng, BrandUse::Both]), $used('brand_id'))->pluck('name', 'id')->all(),
            'models' => $offered(CngModel::query(), $used('model_id'))->get()->groupBy('brand_id')->map(fn ($models): array => $choose + $models->pluck('name', 'id')->all())->all(),
            'colors' => ['' => __('common.none')] + $offered(CngColor::query(), $used('color_id'))->pluck('name', 'id')->all(),
            'totals' => $this->typedTotals(),
        ];
    }
}
