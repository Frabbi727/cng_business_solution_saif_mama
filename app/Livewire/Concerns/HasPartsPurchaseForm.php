<?php

namespace App\Livewire\Concerns;

use App\Models\Part;
use App\Support\Money;
use App\Support\Typed;

/**
 * The boxes of a parts purchase, for a new one and for correcting one.
 */
trait HasPartsPurchaseForm
{
    use BuysFromSupplier, PicksParts;

    protected function newItem(Part $part): array
    {
        return ['part_id' => (string) $part->id, 'qty' => '', 'total' => ''];
    }

    /**
     * @return array<string, mixed>
     */
    private function partsPurchaseOptions(): array
    {
        $amount = fn (mixed $typed): string => Money::parseOrZero(Typed::text($typed)) ?? '0.00';
        $goods = Money::sum(array_map(fn (array $item): string => $amount($item['total'] ?? null), $this->typedItems()));

        return [
            ...$this->partOptions(),
            'suppliers' => $this->supplierChoices(),
            'totals' => ['goods' => $goods, 'dena' => Money::sub($goods, $amount($this->form['paid_now'] ?? null))],
        ];
    }
}
