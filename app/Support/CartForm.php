<?php

namespace App\Support;

/**
 * What was typed for a parts sale, kept outside the page: in a held cart or in the browser. Nothing in it is trusted.
 */
class CartForm
{
    private const MOST_ROWS = 100;

    private const LONGEST_TEXT = 300;

    /**
     * Keep the known fields as text and drop the rest. The date is left out, because the sale happens on the day it is saved.
     *
     * @param  array<mixed>  $form
     * @return array{customer_id: string, new_customer: ?array<string, string>, items: list<array<string, string>>, discount_type: string, discount_value: string, advance_used: string, keep_change: bool, charges: list<array<string, string>>, paid_now: string, lines: list<array<string, string>>, note: string}
     */
    public static function clean(array $form): array
    {
        return [
            ...self::texts($form, ['customer_id', 'discount_type', 'discount_value', 'paid_now', 'advance_used', 'note']),
            'keep_change' => ($form['keep_change'] ?? false) === true,
            'new_customer' => is_array($form['new_customer'] ?? null) ? self::texts($form['new_customer'], ['name', 'phone', 'nid', 'address', 'guarantor_name', 'guarantor_phone']) : null,
            'items' => self::rows($form['items'] ?? null, 'part_id', ['qty', 'unit_price', 'discount_type', 'discount_value']),
            'charges' => self::rows($form['charges'] ?? null, 'charge_type_id', ['amount']),
            'lines' => self::rows($form['lines'] ?? null, 'money_account_id', ['amount', 'note']),
        ];
    }

    /**
     * @param  list<string>  $fields
     * @return list<array<string, string>>
     */
    private static function rows(mixed $rows, string $idField, array $fields): array
    {
        $rows = array_filter(is_array($rows) ? $rows : [], function (mixed $row) use ($idField): bool {
            $id = is_array($row) ? Typed::text($row[$idField] ?? null) : '';

            return ctype_digit($id) && strlen($id) < 19;
        });

        return array_map(fn (array $row): array => self::texts($row, [$idField, ...$fields]), array_slice(array_values($rows), 0, self::MOST_ROWS));
    }

    /**
     * @param  array<mixed>  $values
     * @param  list<string>  $fields
     * @return array<string, string>
     */
    private static function texts(array $values, array $fields): array
    {
        return collect($fields)->mapWithKeys(fn (string $field): array => [$field => mb_substr(Typed::text($values[$field] ?? null), 0, self::LONGEST_TEXT)])->all();
    }
}
