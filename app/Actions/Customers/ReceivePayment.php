<?php

namespace App\Actions\Customers;

use App\Enums\ContractStatus;
use App\Enums\LogAction;
use App\Enums\OperationType;
use App\Enums\PaymentPurpose;
use App\Exceptions\RequestAlreadySavedException;
use App\Models\Contract;
use App\Models\CustomerPayment;
use App\Models\Operation;
use App\Services\ActivityLogger;
use App\Services\ContractCalculator;
use App\Services\ContractReplay;
use App\Services\DayCloseService;
use App\Services\OperationRunner;
use App\Services\PostingService;
use App\Support\BanglaText;
use App\Support\Day;
use App\Support\DocumentNumber;
use App\Support\Money;
use App\Support\PaymentLines;
use App\Support\Typed;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

class ReceivePayment
{
    public function __construct(
        private OperationRunner $operations,
        private PostingService $posting,
        private DayCloseService $days,
        private ContractCalculator $calculator,
        private ContractReplay $replay,
        private ActivityLogger $logger,
    ) {}

    /**
     * Receive money from one customer, on one or more contracts. Each contract gets its own receipt number.
     *
     * @param  array<int|string, mixed>  $amountsByContract  typed amounts by contract id
     * @param  array<mixed>  $paymentLines  typed money accounts and amounts
     *
     * @throws RequestAlreadySavedException
     */
    public function handle(string $requestId, int $customerId, string $date, array $amountsByContract, array $paymentLines, ?string $note = null): Operation
    {
        Gate::authorize('sell');
        $input = ['customer' => $customerId, 'date' => $date, 'amounts' => $amountsByContract, 'lines' => $paymentLines, 'note' => $note];

        return $this->operations->run($requestId, OperationType::CustomerPayment, function () use ($customerId, $date, $amountsByContract, $paymentLines, $note): CustomerPayment {
            $clean = $this->validate($customerId, $date, $amountsByContract, $paymentLines, $note);
            $payments = $this->posting->apply($clean['date'], true, fn (): array => $this->write($clean));

            foreach ($payments as $payment) {
                $this->logger->record(LogAction::Created, $payment, 'log.document.created', $payment->logSummary(), [], $payment->logValues());
            }

            return $payments[0];
        }, $input);
    }

    /**
     * @param  array<string, mixed>  $clean
     * @return list<CustomerPayment>
     */
    private function write(array $clean): array
    {
        $payments = [];
        $lines = $clean['lines'];

        foreach ($clean['contracts'] as $contract) {
            $amount = $clean['amounts'][$contract->id];
            $payment = CustomerPayment::query()->create([
                'receipt_no' => DocumentNumber::next(CustomerPayment::class, 'receipt_no', 'R'),
                'operation_id' => $this->operations->current()->id,
                'contract_id' => $contract->id,
                'amount' => $amount,
                'date' => $clean['date'],
                'note' => $clean['note'],
                'created_by' => Auth::id(),
            ]);
            $payment->setLines(PaymentPurpose::Payment, PaymentLines::take($lines, $amount));
            $this->replay->run($contract);
            $payments[] = $payment->refresh();
        }

        return $payments;
    }

    /**
     * @param  array<int|string, mixed>  $amountsByContract
     * @return array{date: CarbonImmutable, note: ?string, contracts: Collection<int, Contract>, amounts: array<int, string>, lines: list<array{money_account_id: int, amount: string}>, total: string}
     *
     * @throws ValidationException
     */
    public function validate(int $customerId, string $date, array $amountsByContract, mixed $paymentLines, ?string $note): array
    {
        $day = Day::parse($date);
        $note = BanglaText::normalize(Typed::text($note)) ?: null;
        $typed = array_filter($amountsByContract, fn (mixed $amount): bool => is_array($amount) || ! in_array(Typed::text($amount), ['', '0'], true));
        $contracts = Contract::query()->where('customer_id', $customerId)->where('status', ContractStatus::Active)
            ->whereKey(array_filter(array_keys($typed), is_int(...)))->orderBy('sequence')->get();
        $sums = $this->calculator->sums($contracts->modelKeys());
        $amounts = [];
        $errors = array_filter([
            'date' => Day::problem($day),
            'note' => mb_strlen((string) $note) > 300 ? __('money.note_too_long') : null,
            'amounts' => $typed === [] ? __('money.wrong_amount') : ($contracts->count() !== count($typed) ? __('people.contract_not_open') : null),
        ]);

        foreach ($contracts as $contract) {
            $amounts[$contract->id] = Money::parse(Typed::text($typed[$contract->id]));

            if ($amounts[$contract->id] === null) {
                $errors["amounts.{$contract->id}"] = __('money.wrong_amount');
            } elseif (Money::compare($amounts[$contract->id], $sums[$contract->id]['due']) > 0) {
                $errors["amounts.{$contract->id}"] = __('people.above_baki', ['due' => Money::format($sums[$contract->id]['due'])]);
            } elseif ($day !== null && $day->lessThan($contract->date)) {
                $errors['date'] ??= __('cng.before_sale');
            }
        }

        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }

        $this->days->refuseIfClosed(Auth::user(), $day);
        $total = Money::sum($amounts);

        return ['date' => $day, 'note' => $note, 'contracts' => $contracts, 'amounts' => $amounts, 'lines' => PaymentLines::parse($paymentLines, $total, 'lines'), 'total' => $total];
    }
}
