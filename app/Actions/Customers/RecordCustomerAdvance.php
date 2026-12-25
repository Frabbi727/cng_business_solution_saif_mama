<?php

namespace App\Actions\Customers;

use App\Enums\CustomerAdvanceType;
use App\Enums\LogAction;
use App\Enums\OperationType;
use App\Exceptions\BelowZeroException;
use App\Exceptions\RequestAlreadySavedException;
use App\Models\Customer;
use App\Models\CustomerAdvance;
use App\Services\ActivityLogger;
use App\Services\DayCloseService;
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

/**
 * Receives money that a customer leaves for later bills, or gives it back. Only the owner gives money back.
 */
class RecordCustomerAdvance
{
    public function __construct(
        private OperationRunner $operations,
        private PostingService $posting,
        private DayCloseService $days,
        private LedgerService $ledger,
        private ActivityLogger $logger,
    ) {}

    /**
     * @param  array<string, mixed>  $data  customer_id, type, amount, date, lines, note
     *
     * @throws BelowZeroException
     * @throws RequestAlreadySavedException
     */
    public function handle(string $requestId, array $data, bool $acceptBelowZero = false): CustomerAdvance
    {
        Gate::authorize(($data['type'] ?? null) === CustomerAdvanceType::Received->value ? 'sell' : 'owner');

        return $this->operations->run($requestId, OperationType::CustomerAdvance, function () use ($data, $acceptBelowZero): CustomerAdvance {
            $clean = $this->validate($data);
            $advance = new CustomerAdvance(['created_by' => Auth::id()]);
            // Money coming in cannot take an account below zero.
            $this->posting->apply($clean['date'], $acceptBelowZero || $clean['type'] === CustomerAdvanceType::Received, fn () => $this->write($advance, $clean));
            $this->logger->record(LogAction::Created, $advance, 'log.document.created', $advance->logSummary(), [], $advance->logValues());

            return $advance;
        }, $data)->subject;
    }

    /**
     * Also used to correct one.
     *
     * @param  array<string, mixed>  $clean  from validate()
     */
    public function write(CustomerAdvance $advance, array $clean): void
    {
        $advance->fill(collect($clean)->except('lines')->all())->save();
        $advance->setLines($clean['type']->purpose(), $clean['lines']);
        $this->ledger->sync($advance);
        $this->refuseOverspent([$advance->customer_id]);
    }

    /**
     * @param  list<?int>  $customerIds
     *
     * @throws ValidationException when bills used, or the shop gave back, more than the customer left
     */
    public function refuseOverspent(array $customerIds): void
    {
        foreach ($this->ledger->customerAdvances(array_values(array_unique(array_filter($customerIds)))) as $id => $balance) {
            if (Money::compare($balance, '0') < 0) {
                throw ValidationException::withMessages(['item' => __('people.advance_overspent', [
                    'name' => Customer::query()->whereKey($id)->value('name'), 'amount' => Money::format(Money::negate($balance)),
                ])]);
            }
        }
    }

    /**
     * @param  array<string, mixed>  $data
     * @param  CustomerAdvance|null  $existing  the one being corrected, which keeps its customer and kind
     * @return array<string, mixed>
     *
     * @throws ValidationException
     */
    public function validate(array $data, ?CustomerAdvance $existing = null): array
    {
        $clean = [
            'customer_id' => $existing->customer_id ?? Choice::active(Customer::query(), $data['customer_id'] ?? null),
            'type' => $existing->type ?? CustomerAdvanceType::tryFrom(Typed::text($data['type'] ?? null)),
            'amount' => Money::parse(Typed::text($data['amount'] ?? null)),
            'date' => Day::parse(Typed::text($data['date'] ?? null)),
            'note' => BanglaText::normalize(Typed::text($data['note'] ?? null)) ?: null,
        ];
        $errors = array_filter([
            'item' => $clean['customer_id'] === null || $clean['type'] === null ? __('people.choose_customer') : null,
            'amount' => $clean['amount'] === null ? __('money.wrong_amount') : null,
            'date' => Day::problem($clean['date']),
            'note' => mb_strlen((string) $clean['note']) > 300 ? __('money.note_too_long') : null,
        ]);

        if ($errors === [] && $clean['type'] === CustomerAdvanceType::Returned) {
            $held = Money::add($this->ledger->customerAdvances([$clean['customer_id']])[$clean['customer_id']], $existing->amount ?? '0');
            $errors = Money::compare($clean['amount'], $held) > 0 ? ['amount' => __('people.advance_only', ['amount' => Money::format($held)])] : [];
        }

        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }

        if ($existing === null) {
            $this->days->refuseIfClosed(Auth::user(), $clean['date']);
        }

        return [...$clean, 'lines' => PaymentLines::parse($data['lines'] ?? null, $clean['amount'], 'lines', $existing?->paymentLines->pluck('money_account_id')->all() ?? [])];
    }
}
