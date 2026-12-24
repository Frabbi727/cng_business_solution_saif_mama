<?php

namespace App\Support;

use App\Models\MoneyAccount;
use Illuminate\Validation\ValidationException;

/**
 * Reads how one payment was divided over money accounts.
 */
class PaymentLines
{
    /**
     * A single line takes the whole total, so its amount can stay empty. More lines must add up to the total.
     *
     * @param  mixed  $typed  rows of money_account_id and amount
     * @param  string  $field  where messages are shown
     * @param  list<int>  $alsoAllowed  accounts the document already uses, which may be switched off by now
     * @return list<array{money_account_id: int, amount: string}>
     *
     * @throws ValidationException
     */
    public static function parse(mixed $typed, string $total, string $field, array $alsoAllowed = []): array
    {
        if (Money::isZero($total)) {
            return [];
        }

        $rows = is_array($typed) ? array_values(array_filter($typed, is_array(...))) : [];
        $lines = array_map(fn (array $row): array => [
            'money_account_id' => (int) Typed::text($row['money_account_id'] ?? null),
            'amount' => count($rows) === 1 && Typed::text($row['amount'] ?? null) === '' ? $total : Money::parse(Typed::text($row['amount'] ?? null)),
        ], $rows);
        $ids = array_column($lines, 'money_account_id');
        $known = MoneyAccount::query()->whereKey($ids)->where(fn ($query) => $query->where('is_active', true)->orWhereKey($alsoAllowed))->count();

        $problem = match (true) {
            $lines === [] || $known !== count(array_unique($ids)) => __('money.choose_account'),
            count(array_unique($ids)) !== count($ids) => __('money.account_twice'),
            in_array(null, array_column($lines, 'amount'), true) => __('money.wrong_amount'),
            Money::compare(Money::sum(array_column($lines, 'amount')), $total) !== 0 => __('money.lines_differ', ['total' => Money::format($total)]),
            default => null,
        };

        if ($problem !== null) {
            throw ValidationException::withMessages([$field => $problem]);
        }

        return $lines;
    }
}
