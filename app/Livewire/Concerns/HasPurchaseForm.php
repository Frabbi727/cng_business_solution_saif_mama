<?php

namespace App\Livewire\Concerns;

use App\Enums\BrandUse;
use App\Models\Brand;
use App\Models\CngColor;
use App\Models\CngModel;
use App\Models\Supplier;
use App\Support\Money;
use App\Support\Typed;

/**
 * The boxes of a CNG purchase, for a new one and for correcting one.
 */
trait HasPurchaseForm
{
    use HasPaymentLines;

    protected function lineFields(): array
    {
        return ['paid_lines', 'extra_lines'];
    }

    /**
     * An empty row, with the brand and model of the row before it.
     *
     * @return array<string, string>
     */
    private function emptyUnit(): array
    {
        $last = collect($this->form['units'] ?? [])->last();
        $brandId = is_array($last) ? Typed::text($last['brand_id'] ?? null) : '';

        return [
            'id' => '', 'brand_id' => $brandId, 'model_id' => is_array($last) ? Typed::text($last['model_id'] ?? null) : '',
            'color_id' => '', 'chassis_no' => '', 'engine_no' => '', 'price' => '', 'extra_share' => '',
        ];
    }

    public function addUnit(): void
    {
        $this->form['units'] = [...array_values((array) ($this->form['units'] ?? [])), $this->emptyUnit()];
    }

    public function removeUnit(int $index): void
    {
        $units = (array) ($this->form['units'] ?? []);

        if (count($units) > 1) {
            unset($units[$index]);
            $this->form['units'] = array_values($units);
        }
    }

    /**
     * What the goods cost and what stays unpaid, from what is typed so far.
     *
     * @return array{goods: string, dena: string}
     */
    private function typedTotals(): array
    {
        $amount = fn (mixed $typed): string => Money::parseOrZero(Typed::text($typed)) ?? '0.00';
        $goods = Money::sum(array_map(fn (mixed $unit): string => $amount(is_array($unit) ? $unit['price'] ?? null : null), (array) ($this->form['units'] ?? [])));

        return ['goods' => $goods, 'dena' => Money::sub($goods, $amount($this->form['paid_now'] ?? null))];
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
            'suppliers' => $choose + $offered(Supplier::query(), array_filter([Typed::text($this->filledWith['supplier_id'] ?? null)], ctype_digit(...)))->pluck('name', 'id')->all(),
            'brands' => $choose + $offered(Brand::query()->whereIn('used_for', [BrandUse::Cng, BrandUse::Both]), $used('brand_id'))->pluck('name', 'id')->all(),
            'models' => $offered(CngModel::query(), $used('model_id'))->get()->groupBy('brand_id')->map(fn ($models): array => $choose + $models->pluck('name', 'id')->all())->all(),
            'colors' => ['' => __('common.none')] + $offered(CngColor::query(), $used('color_id'))->pluck('name', 'id')->all(),
            'totals' => $this->typedTotals(),
        ];
    }
}
