<?php

namespace App\Livewire\Concerns;

use App\Actions\Parts\SellParts;
use App\Enums\DiscountType;
use App\Models\ChargeType;
use App\Models\Part;
use App\Models\PartSale;
use App\Support\Money;
use App\Support\Quantity;
use App\Support\Typed;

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
     * Put a product on the bill. One that is there already gets more instead.
     */
    public function addPart(int $id, string $qty = '1'): void
    {
        $qty = Quantity::parse($qty) ?? '1';
        $part = Part::query()->offered()->find($id);
        $index = array_find_key($this->typedItems(), fn (array $item): bool => Typed::text($item['part_id'] ?? null) === (string) $id);
        $this->reset('partSearch');

        if ($index !== null) {
            $items = $this->typedItems();
            $now = Quantity::parseOrZero(Typed::text($items[$index]['qty'] ?? null)) ?? '0';
            $items[$index]['qty'] = Quantity::format(bcadd($now, $qty, 3));
            $this->form['items'] = $items;
        } elseif ($part !== null) {
            $this->form['items'] = [...$this->typedItems(), ['qty' => Quantity::format($qty)] + $this->newItem($part)];
        }
    }

    /**
     * Put a charge on the bill, once each.
     */
    public function addCharge(int $id): void
    {
        $charges = $this->typedCharges();

        if (ChargeType::active()->whereKey($id)->exists() && ! in_array((string) $id, array_column($charges, 'charge_type_id'), true)) {
            $this->form['charges'] = [...$charges, ['charge_type_id' => (string) $id, 'amount' => '']];
        }
    }

    public function removeCharge(int $index): void
    {
        $charges = $this->typedCharges();
        unset($charges[$index]);
        $this->form['charges'] = array_values($charges);
        $this->resetErrorBag();
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function typedCharges(): array
    {
        return array_values(array_filter((array) ($this->form['charges'] ?? []), is_array(...)));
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
     * @param  array<string, mixed>|null  $form  the form as it would be saved, when that differs from what is typed
     * @return array<string, mixed>
     */
    private function partSaleOptions(?PartSale $existing = null, ?array $form = null): array
    {
        [$bill] = app(SellParts::class)->read($form ?? $this->form, $existing);

        return [
            ...$this->partOptions(),
            ...$this->customerOptions(),
            'bill' => $bill,
            'baki' => $bill['paid_now'] === null ? null : Money::sub($bill['total'], $bill['paid_now']),
            'chargeTypes' => ChargeType::query()->orderBy('id')->get()->keyBy('id'),
            'discountTypes' => ['' => __('cng.no_discount')] + collect(DiscountType::cases())->mapWithKeys(fn (DiscountType $type): array => [$type->value => $type->label()])->all(),
        ];
    }
}
