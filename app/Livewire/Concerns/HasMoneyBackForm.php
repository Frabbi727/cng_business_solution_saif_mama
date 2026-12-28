<?php

namespace App\Livewire\Concerns;

use App\Models\Lending;
use App\Services\LendingCalculator;
use App\Support\Money;
use App\Support\Typed;

/**
 * The boxes of lent money that came back. Pair with <x-money-back-fields>.
 */
trait HasMoneyBackForm
{
    use HasPaymentLines, SplitsPayment;

    protected function lineFields(): array
    {
        return ['lines'];
    }

    /**
     * The payment that is being corrected, if any. Its money does not count as back yet.
     */
    protected function correctedPayment(): ?int
    {
        return null;
    }

    protected function suggestedSplit(string $amount): ?array
    {
        $lending = $this->chosenLending();

        return $lending === null ? null : app(LendingCalculator::class)->suggest($lending, $amount, $this->correctedPayment());
    }

    private function chosenLending(): ?Lending
    {
        $id = Typed::text($this->form['lending_id'] ?? null);

        return ctype_digit($id) && strlen($id) < 19 ? Lending::query()->standing()->with('borrower')->find((int) $id) : null;
    }

    /**
     * Lendings with money or interest still to come, and the one already chosen.
     *
     * @return array<string, mixed>
     */
    private function moneyBackOptions(): array
    {
        $chosen = $this->chosenLending();
        $sums = array_filter(app(LendingCalculator::class)->sums(null),
            fn (array $sum, int $id): bool => $id === $chosen?->id || ! Money::isZero($sum['left']) || ! Money::isZero($sum['interest_left']), ARRAY_FILTER_USE_BOTH);

        return [
            'lending' => $chosen,
            'sum' => $chosen === null ? null : $sums[$chosen->id],
            'lendings' => ['' => __('common.choose')] + Lending::query()->with('borrower')->findMany(array_keys($sums))
                ->sortBy(fn (Lending $lending): array => [mb_strtolower($lending->borrower->name), $lending->date->toDateString(), $lending->id])
                ->mapWithKeys(fn (Lending $lending): array => [$lending->id => collect([$lending->borrower->name, $lending->description, $lending->date->format('d/m/Y')])->filter()->join(', ').' ('.Money::format($sums[$lending->id]['left']).')'])->all(),
        ];
    }
}
