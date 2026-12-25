<?php

namespace App\Livewire\Concerns;

use App\Models\MoneyAccount;
use App\Models\PaymentLine;
use Illuminate\Support\Collection;

/**
 * One or more money accounts for a payment in the form. Pair with <x-payment-lines>.
 */
trait HasPaymentLines
{
    /**
     * The form fields that hold payment lines.
     *
     * @return list<string>
     */
    abstract protected function lineFields(): array;

    /**
     * One line on the first account.
     *
     * @return list<array{money_account_id: string, amount: string}>
     */
    protected function firstLine(): array
    {
        return [['money_account_id' => (string) MoneyAccount::active()->orderBy('id')->value('id'), 'amount' => '']];
    }

    /**
     * The saved lines as the form shows them.
     *
     * @param  Collection<int, PaymentLine>  $lines
     * @return list<array{money_account_id: string, amount: string}>
     */
    protected function typedLines(Collection $lines): array
    {
        return $lines->isEmpty() ? $this->firstLine() : $lines->map(fn (PaymentLine $line): array => [
            'money_account_id' => (string) $line->money_account_id,
            'amount' => $lines->count() === 1 ? '' : $line->amount,
            ...($line->note === null ? [] : ['note' => $line->note]),
        ])->values()->all();
    }

    public function addLine(string $field): void
    {
        if (in_array($field, $this->lineFields(), true)) {
            $lines = array_values((array) ($this->form[$field] ?? []));
            $used = array_map(fn (mixed $line): string => (string) (is_array($line) ? $line['money_account_id'] ?? '' : ''), $lines);
            $free = MoneyAccount::active()->whereKeyNot(array_filter($used, ctype_digit(...)))->orderBy('id')->value('id');
            $this->form[$field] = [...$lines, ['money_account_id' => (string) $free, 'amount' => '']];
        }
    }

    public function removeLine(string $field, int $index): void
    {
        if (in_array($field, $this->lineFields(), true)) {
            $lines = array_values((array) ($this->form[$field] ?? []));
            unset($lines[$index]);
            $lines = array_values($lines);

            if (count($lines) === 1 && is_array($lines[0])) {
                $lines[0]['amount'] = '';
            }

            $this->form[$field] = $lines === [] ? $this->firstLine() : $lines;
        }
    }

    /**
     * @param  iterable<int>  $alsoShown  accounts already used, which may be switched off by now
     * @return array<int, string>
     */
    protected function moneyAccounts(iterable $alsoShown = []): array
    {
        return MoneyAccount::query()->where('is_active', true)->orWhereIn('id', [...$alsoShown])->orderBy('id')->pluck('name', 'id')->all();
    }
}
