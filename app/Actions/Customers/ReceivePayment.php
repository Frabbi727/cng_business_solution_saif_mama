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
use App\Models\PartSale;
use App\Services\ActivityLogger;
use App\Services\ContractCalculator;
use App\Services\ContractReplay;
use App\Services\DayCloseService;
use App\Services\LedgerService;
use App\Services\OperationRunner;
use App\Services\PartSaleCalculator;
use App\Services\PostingService;
use App\Support\BanglaText;
use App\Support\Day;
use App\Support\DocumentNumber;
use App\Support\Money;
use App\Support\PaymentLines;
use App\Support\Typed;
use Carbon\CarbonImmutable;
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
        private PartSaleCalculator $partSales,
        private LedgerService $ledger,
        private ActivityLogger $logger,
    ) {}

    /**
     * Receive money from one customer, on one or more contracts and parts bills. Each gets its own receipt number, and one printed receipt shows them all.
     *
     * @param  array<int|string, mixed>  $amountsByContract  typed amounts by contract id
     * @param  array<mixed>  $paymentLines  typed money accounts and amounts
     * @param  array<int|string, mixed>  $amountsBySale  typed amounts by parts sale id
     *
     * @throws RequestAlreadySavedException
     */
    public function handle(string $requestId, int $customerId, string $date, array $amountsByContract, array $paymentLines, ?string $note = null, array $amountsBySale = []): Operation
    {
        Gate::authorize('sell');
        $input = ['customer' => $customerId, 'date' => $date, 'amounts' => $amountsByContract, 'sales' => $amountsBySale, 'lines' => $paymentLines, 'note' => $note];

        return $this->operations->run($requestId, OperationType::CustomerPayment, function () use ($customerId, $date, $amountsByContract, $paymentLines, $note, $amountsBySale): CustomerPayment {
            $clean = $this->validate($customerId, $date, $amountsByContract, $paymentLines, $note, $amountsBySale);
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

        foreach ($clean['bills'] as ['bill' => $bill, 'amount' => $amount]) {
            $payment = CustomerPayment::query()->create([
                'receipt_no' => DocumentNumber::next(CustomerPayment::class, 'receipt_no', 'R'),
                'operation_id' => $this->operations->current()->id,
                $bill instanceof PartSale ? 'part_sale_id' : 'contract_id' => $bill->id,
                'amount' => $amount,
                'date' => $clean['date'],
                'note' => $clean['note'],
                'created_by' => Auth::id(),
            ]);
            $payment->setLines(PaymentPurpose::Payment, PaymentLines::take($lines, $amount));

            if ($bill instanceof PartSale) {
                $this->ledger->sync($payment->load(CustomerPayment::entryRelations()));
            } else {
                $this->replay->run($bill);
            }

            $payments[] = $payment->refresh();
        }

        return $payments;
    }

    /**
     * @param  array<int|string, mixed>  $amountsByContract
     * @param  array<int|string, mixed>  $amountsBySale
     * @return array{date: CarbonImmutable, note: ?string, bills: list<array{bill: Contract|PartSale, amount: string}>, lines: list<array{money_account_id: int, amount: string}>, total: string}
     *
     * @throws ValidationException
     */
    public function validate(int $customerId, string $date, array $amountsByContract, mixed $paymentLines, ?string $note, array $amountsBySale = []): array
    {
        $day = Day::parse($date);
        $note = BanglaText::normalize(Typed::text($note)) ?: null;
        $isTyped = fn (mixed $amount): bool => is_array($amount) || ! in_array(Typed::text($amount), ['', '0'], true);
        $typed = ['amounts' => array_filter($amountsByContract, $isTyped), 'sales' => array_filter($amountsBySale, $isTyped)];
        $contracts = Contract::query()->where('customer_id', $customerId)->where('status', ContractStatus::Active)
            ->whereKey(array_filter(array_keys($typed['amounts']), is_int(...)))->get();
        $sales = $this->partSales->openOf($customerId)->whereIn('id', array_keys($typed['sales']));
        $sums = ['amounts' => $this->calculator->sums($contracts->modelKeys()), 'sales' => $this->partSales->sums($sales->modelKeys())];
        $bills = [];
        $errors = array_filter([
            'date' => Day::problem($day),
            'note' => mb_strlen((string) $note) > 300 ? __('money.note_too_long') : null,
            'amounts' => match (true) {
                $typed['amounts'] === [] && $typed['sales'] === [] => __('money.wrong_amount'),
                $contracts->count() !== count($typed['amounts']) => __('people.contract_not_open'),
                $sales->count() !== count($typed['sales']) => __('people.bill_not_open'),
                default => null,
            },
        ]);

        // Oldest first, whatever it is for.
        foreach ($contracts->toBase()->concat($sales)->sortBy('sequence') as $bill) {
            $group = $bill instanceof PartSale ? 'sales' : 'amounts';
            $amount = Money::parse(Typed::text($typed[$group][$bill->id]));
            $due = $sums[$group][$bill->id]['due'];

            if ($amount === null) {
                $errors["{$group}.{$bill->id}"] = __('money.wrong_amount');
            } elseif (Money::compare($amount, $due) > 0) {
                $errors["{$group}.{$bill->id}"] = __('people.above_baki', ['due' => Money::format($due)]);
            } elseif ($day !== null && $day->lessThan($bill->date)) {
                $errors['date'] ??= __('cng.before_sale');
            }

            $bills[] = ['bill' => $bill, 'amount' => $amount];
        }

        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }

        $this->days->refuseIfClosed(Auth::user(), $day);
        $total = Money::sum(array_column($bills, 'amount'));

        return ['date' => $day, 'note' => $note, 'bills' => $bills, 'lines' => PaymentLines::parse($paymentLines, $total, 'lines'), 'total' => $total];
    }
}
