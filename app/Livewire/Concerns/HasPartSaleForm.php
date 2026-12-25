<?php

namespace App\Livewire\Concerns;

use App\Actions\Parts\SellParts;
use App\Enums\DiscountType;
use App\Models\Part;
use App\Models\PartSale;
use App\Support\Money;

/**
 * The boxes of a parts bill, for a new one and for correcting one.
 */
trait HasPartSaleForm
{
    use HasPaymentLines, PicksCustomer, PicksParts;

    protected function lineFields(): array
    {
        return ['lines'];
    }

    protected function newItem(Part $part): array
    {
        return ['part_id' => (string) $part->id, 'qty' => '1', 'unit_price' => preg_replace('/\.00$/', '', $part->sale_price), 'discount_type' => '', 'discount_value' => ''];
    }

    /**
     * The customer pays everything now.
     */
    public function payAll(): void
    {
        $this->form['paid_now'] = app(SellParts::class)->read($this->form)[0]['total'];
        $this->resetErrorBag('form.paid_now');
    }

    /**
     * @return array<string, mixed>
     */
    private function partSaleOptions(?PartSale $existing = null): array
    {
        [$bill] = app(SellParts::class)->read($this->form, $existing);

        return [
            ...$this->partOptions(),
            ...$this->customerOptions(),
            'bill' => $bill,
            'baki' => $bill['paid_now'] === null ? null : Money::sub($bill['total'], $bill['paid_now']),
            'discountTypes' => ['' => __('cng.no_discount')] + collect(DiscountType::cases())->mapWithKeys(fn (DiscountType $type): array => [$type->value => $type->label()])->all(),
        ];
    }
}
