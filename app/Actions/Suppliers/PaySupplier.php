<?php

namespace App\Actions\Suppliers;

use App\Enums\LogAction;
use App\Enums\OperationType;
use App\Enums\PaymentPurpose;
use App\Enums\SupplierPaymentType;
use App\Exceptions\BelowZeroException;
use App\Exceptions\RequestAlreadySavedException;
use App\Models\Supplier;
use App\Models\SupplierPayment;
use App\Services\ActivityLogger;
use App\Services\LedgerService;
use App\Services\OperationRunner;
use App\Services\PostingService;
use App\Support\BanglaText;
use App\Support\Choice;
use App\Support\Day;
use App\Support\Money;
use App\Support\PaymentLines;
use App\Support\Typed;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

class PaySupplier
{
    public function __construct(
        private OperationRunner $operations,
        private PostingService $posting,
        private LedgerService $ledger,
        private ActivityLogger $logger,
    ) {}

    /**
     * Pay a supplier, or take back an advance.
     *
     * @param  array<string, mixed>  $data  type, supplier_id, amount, date, note, lines
     *
     * @throws BelowZeroException
     * @throws RequestAlreadySavedException
     */
    public function handle(string $requestId, array $data, bool $acceptBelowZero = false): SupplierPayment
    {
        Gate::authorize('owner');

        return $this->operations->run($requestId, OperationType::SupplierPayment, function () use ($data, $acceptBelowZero): SupplierPayment {
            $clean = $this->validate($data);
            $payment = new SupplierPayment(['created_by' => Auth::id()]);
            $this->posting->apply($clean['date'], $acceptBelowZero, fn () => $this->write($payment, $clean));
            $this->logger->record(LogAction::Created, $payment, 'log.document.created', $payment->logSummary(), [], $payment->logValues());

            return $payment;
        }, $data)->subject;
    }

    /**
     * @param  array<string, mixed>  $clean  from validate()
     *
     * @throws ValidationException when more comes back than was paid ahead
     */
    public function write(SupplierPayment $payment, array $clean): void
    {
        $payment->fill(collect($clean)->except('lines')->all())->save();
        $payment->unsetRelation('supplier');
        $payment->setLines(PaymentPurpose::Payment, $payment->type === SupplierPaymentType::Paid ? $clean['lines'] : []);
        $payment->setLines(PaymentPurpose::Refund, $payment->type === SupplierPaymentType::Refunded ? $clean['lines'] : []);
        $this->ledger->sync($payment);

        if ($payment->type === SupplierPaymentType::Refunded && Money::compare($this->ledger->supplierBalance($payment->supplier), '0') > 0) {
            throw ValidationException::withMessages(['amount' => __('people.refund_above_advance')]);
        }
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     *
     * @throws ValidationException
     */
    public function validate(array $data, ?SupplierPayment $existing = null): array
    {
        $clean = [
            'type' => SupplierPaymentType::tryFrom(Typed::text($data['type'] ?? null)),
            // Someone switched off can still be owed money.
            'supplier_id' => Choice::any(Supplier::query(), $data['supplier_id'] ?? null),
            'amount' => Money::parse(Typed::text($data['amount'] ?? null)),
            'date' => Day::parse(Typed::text($data['date'] ?? null)),
            'note' => BanglaText::normalize(Typed::text($data['note'] ?? null)) ?: null,
        ];
        $errors = array_filter([
            'type' => $clean['type'] === null ? __('money.choose_type') : null,
            'supplier_id' => $clean['supplier_id'] === null ? __('people.choose_supplier') : null,
            'amount' => $clean['amount'] === null ? __('money.wrong_amount') : null,
            'date' => Day::problem($clean['date']),
            'note' => mb_strlen((string) $clean['note']) > 300 ? __('money.note_too_long') : null,
        ]);

        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }

        return [...$clean, 'lines' => PaymentLines::parse($data['lines'] ?? null, $clean['amount'], 'lines', $existing?->paymentLines->pluck('money_account_id')->all() ?? [])];
    }
}
