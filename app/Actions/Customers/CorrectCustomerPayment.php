<?php

namespace App\Actions\Customers;

use App\Actions\DocumentCorrection;
use App\Enums\PaymentPurpose;
use App\Ledger\Document;
use App\Models\CustomerPayment;
use App\Models\PartSale;
use App\Services\ContractReplay;
use App\Services\PartSaleCalculator;
use App\Support\BanglaText;
use App\Support\Day;
use App\Support\Money;
use App\Support\PaymentLines;
use App\Support\Typed;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\ValidationException;

/**
 * Corrects one receipt. The payment of a settlement is corrected with its settlement.
 */
class CorrectCustomerPayment extends DocumentCorrection
{
    protected function find(int $id): CustomerPayment
    {
        $payment = CustomerPayment::query()->findOrFail($id);

        if ($payment->settlement_id !== null) {
            throw ValidationException::withMessages(['item' => __('cng.correct_settlement_instead')]);
        }

        return $payment;
    }

    /**
     * @param  CustomerPayment  $document
     */
    protected function validate(Model&Document $document, array $data): array
    {
        $date = Day::parse(Typed::text($data['date'] ?? null));
        $amount = Money::parse(Typed::text($data['amount'] ?? null));
        $note = BanglaText::normalize(Typed::text($data['note'] ?? null)) ?: null;
        $errors = array_filter([
            'date' => Day::problem($date) ?? ($date->lessThan($document->bill()->date) ? __('cng.before_sale') : null),
            'amount' => $amount === null ? __('money.wrong_amount') : null,
            'note' => mb_strlen((string) $note) > 300 ? __('money.note_too_long') : null,
        ]);

        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }

        return ['date' => $date, 'amount' => $amount, 'note' => $note, 'lines' => PaymentLines::parse($data['lines'] ?? null, $amount, 'lines', $document->paymentLines->pluck('money_account_id')->all())];
    }

    /**
     * @param  CustomerPayment  $document
     */
    protected function change(Model&Document $document, array $clean): void
    {
        // Until the replay the interest part may not be more than a smaller amount.
        $document->fill([...collect($clean)->except('lines')->all(), 'interest_part' => '0.00'])->save();
        $document->setLines(PaymentPurpose::Payment, $clean['lines']);
        $this->follow($document);
        $document->refresh();
    }

    /**
     * @param  CustomerPayment  $document
     */
    protected function delete(Model&Document $document, string $reason): void
    {
        $document->save();
        $this->ledger->sync($document);
        $this->follow($document);
    }

    /**
     * Bring the contract or parts bill up to date.
     */
    private function follow(CustomerPayment $payment): void
    {
        $bill = $payment->bill();

        if ($bill instanceof PartSale) {
            app(PartSaleCalculator::class)->refuseOverpaid($bill);
            $this->ledger->sync($payment->load(CustomerPayment::entryRelations()));
        } else {
            app(ContractReplay::class)->run($bill);
        }
    }
}
