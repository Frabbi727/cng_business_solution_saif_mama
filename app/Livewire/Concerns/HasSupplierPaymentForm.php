<?php

namespace App\Livewire\Concerns;

use App\Models\Supplier;
use App\Services\LedgerService;
use App\Support\Money;
use App\Support\Typed;

/**
 * The boxes of a supplier payment, for a new one and for correcting one.
 */
trait HasSupplierPaymentForm
{
    use HasPaymentLines;

    protected function lineFields(): array
    {
        return ['lines'];
    }

    /**
     * Suppliers who are switched on, still have a balance, or are already chosen.
     *
     * @return array<string, mixed>
     */
    private function supplierPaymentOptions(): array
    {
        $chosen = Typed::text($this->form['supplier_id'] ?? null);
        $suppliers = Supplier::query()->orderBy('name')->get();
        $balances = app(LedgerService::class)->supplierBalances($suppliers->modelKeys());

        return [
            'suppliers' => ['' => __('common.choose')] + $suppliers
                ->filter(fn (Supplier $supplier): bool => $supplier->is_active || ! Money::isZero($balances[$supplier->id]) || (string) $supplier->id === $chosen)
                ->mapWithKeys(fn (Supplier $supplier): array => [$supplier->id => $this->nameWithBalance($supplier, $balances[$supplier->id])])->all(),
            'supplier' => $suppliers->first(fn (Supplier $supplier): bool => (string) $supplier->id === $chosen),
            'balance' => ctype_digit($chosen) ? $balances[(int) $chosen] ?? null : null,
        ];
    }

    private function nameWithBalance(Supplier $supplier, string $balance): string
    {
        return match (Money::compare($balance, '0')) {
            1 => "{$supplier->name} (".__('people.dena').' '.Money::format($balance).')',
            -1 => "{$supplier->name} (".__('people.advance').' '.Money::format(Money::negate($balance)).')',
            default => $supplier->name,
        };
    }
}
