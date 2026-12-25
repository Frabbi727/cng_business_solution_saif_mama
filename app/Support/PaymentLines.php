<?php

namespace App\Support;

use App\Models\MoneyAccount;
use Illuminate\Validation\ValidationException;

/**
 * Reads how one payment was divided over money accounts.
 */
class PaymentLines
{
    private const LONGEST_NOTE = 100;

    /**
     * A single line takes the whole total, so its amount can stay empty. More lines must add up to the total.
     *
     * @param  mixed  $typed  rows of money_account_id and amount, and a note when there is one
     * @param  string  $field  where messages are shown
     * @param  list<int>  $alsoAllowed  accounts the document already uses, which may be switched off by now
     * @return list<array{money_account_id: int, amount: string, note?: string}>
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
            ...array_filter(['note' => BanglaText::normalize(Typed::text($row['note'] ?? null))], fn (string $note): bool => $note !== ''),
        ], $rows);
        $ids = array_column($lines, 'money_account_id');
        $known = MoneyAccount::query()->whereKey($ids)->where(fn ($query) => $query->where('is_active', true)->orWhereKey($alsoAllowed))->count();

        $problem = match (true) {
            $lines === [] || $known !== count(array_unique($ids)) => __('money.choose_account'),
            count(array_unique($ids)) !== count($ids) => __('money.account_twice'),
            max([0, ...array_map(mb_strlen(...), array_column($lines, 'note'))]) > self::LONGEST_NOTE => __('money.payment_note_too_long', ['most' => self::LONGEST_NOTE]),
            in_array(null, array_column($lines, 'amount'), true) => __('money.wrong_amount'),
            Money::compare(Money::sum(array_column($lines, 'amount')), $total) !== 0 => __('money.lines_differ', ['total' => Money::format($total)]),
            default => null,
        };

        if ($problem !== null) {
            throw ValidationException::withMessages([$field => $problem]);
        }

        return $lines;
    }

    /**
     * Take an amount off the front of the lines, using up each money account in the order it was typed.
     *
     * @param  list<array{money_account_id: int, amount: string}>  $lines  what is left stays in here
     * @return list<array{money_account_id: int, amount: string}>
     */
    public static function take(array &$lines, string $amount): array
    {
        $taken = [];

        while (Money::compare($amount, '0') > 0 && $lines !== []) {
            $part = Money::compare($lines[0]['amount'], $amount) > 0 ? $amount : $lines[0]['amount'];
            $taken[] = ['money_account_id' => $lines[0]['money_account_id'], 'amount' => $part];
            $amount = Money::sub($amount, $part);
            $lines[0]['amount'] = Money::sub($lines[0]['amount'], $part);

            if (Money::isZero($lines[0]['amount'])) {
                array_shift($lines);
            }
        }

        return $taken;
    }
}
