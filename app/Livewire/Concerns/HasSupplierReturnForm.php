<?php

namespace App\Livewire\Concerns;

use App\Actions\Parts\ReturnToSupplier;
use App\Models\Part;
use App\Models\Supplier;
use App\Services\LedgerService;
use App\Support\Money;
use App\Support\Quantity;
use App\Support\Typed;

/**
 * The boxes for giving products back to a supplier, for a new return and for correcting one. Pair with <x-supplier-return-fields>.
 */
trait HasSupplierReturnForm
{
    use BuysFromSupplier, PicksParts;

    protected function lineFields(): array
    {
        return ['lines'];
    }

    protected function newItem(Part $part): array
    {
        return ['part_id' => (string) $part->id, 'qty' => '', 'value' => ''];
    }

    /**
     * A new quantity suggests its value again. The owner can still change it.
     */
    public function updatedForm(mixed $typed, ?string $key = null): void
    {
        if (preg_match('/^items\.(\d+)\.qty$/', (string) $key, $match) !== 1) {
            return;
        }

        $qty = Quantity::parse(Typed::text($typed));
        $partId = (int) Typed::text($this->form['items'][$match[1]]['part_id'] ?? null);
        $this->form['items'][$match[1]]['value'] = $qty === null ? '' : (string) app(ReturnToSupplier::class)->suggestedValue($this->typedSupplier()?->id, $partId, $qty);
    }

    private function typedSupplier(): ?Supplier
    {
        $id = Typed::text($this->form['supplier_id'] ?? null);

        return ctype_digit($id) && strlen($id) < 19 ? Supplier::query()->find((int) $id) : null;
    }

    /**
     * @return array<string, mixed>
     */
    private function supplierReturnOptions(): array
    {
        $supplier = $this->typedSupplier();

        return [
            ...$this->partOptions(),
            'suppliers' => $this->supplierChoices(),
            'balance' => $supplier === null ? null : app(LedgerService::class)->supplierBalance($supplier),
            'value' => Money::sum(array_map(fn (array $item): string => Money::parse(Typed::text($item['value'] ?? null)) ?? '0.00', $this->typedItems())),
        ];
    }
}
