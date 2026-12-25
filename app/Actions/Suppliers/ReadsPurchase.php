<?php

namespace App\Actions\Suppliers;

use App\Models\Purchase;
use App\Models\Supplier;
use App\Support\BanglaText;
use App\Support\Choice;
use App\Support\Day;
use App\Support\Money;
use App\Support\PaymentLines;
use App\Support\Typed;
use Illuminate\Validation\ValidationException;

/**
 * What buying CNGs and buying parts have in common: supplier, day, other cost and the money paid.
 */
trait ReadsPurchase
{
    /**
     * @param  array<string, mixed>  $data
     * @param  Purchase|null  $existing  the purchase being corrected
     * @return array{array<string, mixed>, array<string, string>} clean values, and messages by field
     */
    private function readPurchase(array $data, ?Purchase $existing): array
    {
        $date = Day::parse(Typed::text($data['date'] ?? null));
        $typedExtra = Typed::text($data['extra_cost'] ?? null);
        $typedPaid = Typed::text($data['paid_now'] ?? null);
        $clean = [
            'date' => $date,
            'supplier_id' => Choice::active(Supplier::query(), $data['supplier_id'] ?? null, $existing?->supplier_id),
            'invoice_no' => BanglaText::normalize(Typed::text($data['invoice_no'] ?? null)) ?: null,
            'note' => BanglaText::normalize(Typed::text($data['note'] ?? null)) ?: null,
            'extra_cost' => $typedExtra === '' ? '0.00' : Money::parseOrZero($typedExtra),
            'paid_now' => $typedPaid === '' ? '0.00' : Money::parseOrZero($typedPaid),
        ];

        return [$clean, array_filter([
            'date' => Day::problem($date),
            'supplier_id' => $clean['supplier_id'] === null ? __('people.choose_supplier') : null,
            'invoice_no' => mb_strlen((string) $clean['invoice_no']) > 60 ? __('money.note_too_long') : null,
            'note' => mb_strlen((string) $clean['note']) > 300 ? __('money.note_too_long') : null,
            'extra_cost' => $clean['extra_cost'] === null ? __('money.wrong_amount') : null,
            'paid_now' => $clean['paid_now'] === null ? __('money.wrong_amount') : null,
        ])];
    }

    /**
     * The money accounts, once the amounts are known to be right.
     *
     * @param  array<string, mixed>  $clean
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     *
     * @throws ValidationException
     */
    private function withPaymentLines(array $clean, array $data, ?Purchase $existing): array
    {
        $used = $existing?->paymentLines->pluck('money_account_id')->all() ?? [];
        $clean['extra_lines'] = PaymentLines::parse($data['extra_lines'] ?? null, $clean['extra_cost'], 'extra_lines', $used);
        $clean['paid_lines'] = PaymentLines::parse($data['paid_lines'] ?? null, $clean['paid_now'], 'paid_lines', $used);

        return $clean;
    }
}
