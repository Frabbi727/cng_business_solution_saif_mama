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
    use HasPaymentLines;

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

    /**
     * Suggest the split for a new amount. When one part is typed, the other one follows.
     */
    public function updatedForm(mixed $typed, ?string $key = null): void
    {
        $amount = Money::parse(Typed::text($this->form['amount'] ?? null));

        if ($amount === null) {
            return;
        }

        if ($key === 'amount' || $key === 'lending_id') {
            $lending = $this->chosenLending();

            if ($lending !== null) {
                $this->form = [...$this->form, ...app(LendingCalculator::class)->suggest($lending, $amount, $this->correctedPayment())];
            }
        } elseif ($key === 'principal' || $key === 'interest') {
            $part = Money::parseOrZero(Typed::text($typed));

            if ($part !== null && Money::compare($part, $amount) <= 0) {
                $this->form[$key === 'principal' ? 'interest' : 'principal'] = Money::sub($amount, $part);
            }
        }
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
