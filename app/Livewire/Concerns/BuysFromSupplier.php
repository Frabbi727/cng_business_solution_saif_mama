<?php

namespace App\Livewire\Concerns;

use App\Models\Supplier;
use App\Services\DayCloseService;
use App\Support\Money;
use App\Support\Typed;

/**
 * What the pages for buying CNGs and buying parts have in common.
 */
trait BuysFromSupplier
{
    use HasPaymentLines;

    protected function lineFields(): array
    {
        return ['paid_lines', 'extra_lines'];
    }

    /**
     * Suppliers who are switched on, and the one already on the purchase.
     *
     * @return array<int|string, string>
     */
    private function supplierChoices(): array
    {
        $saved = Typed::text($this->filledWith['supplier_id'] ?? null);

        return ['' => __('common.choose')] + Supplier::query()
            ->where(fn ($query) => $query->where('is_active', true)->when(ctype_digit($saved), fn ($query) => $query->orWhere('id', $saved)))
            ->orderBy('name')->pluck('name', 'id')->all();
    }

    /**
     * What is bought, and what stays as dena or advance.
     *
     * @param  string  $textKey  a text with :amount, :supplier and :paid
     * @param  array<string, string|int>  $about  the other words of that text
     * @param  array<string, mixed>  $data  the clean values
     */
    private function purchaseQuestion(string $textKey, array $about, string $goods, array $data): string
    {
        $dena = Money::sub($goods, $data['paid_now']);

        return implode(' ', array_filter([
            app(DayCloseService::class)->isClosed($data['date']) ? __('money.missed_before_count') : null,
            __($textKey, [
                ...$about,
                'amount' => Money::format($goods),
                'supplier' => Supplier::query()->whereKey($data['supplier_id'])->value('name'),
                'paid' => Money::format($data['paid_now']),
            ]),
            match (Money::compare($dena, '0')) {
                1 => __('cng.leaves_dena', ['amount' => Money::format($dena)]),
                -1 => __('cng.leaves_advance', ['amount' => Money::format(Money::negate($dena))]),
                default => null,
            },
        ]));
    }
}
