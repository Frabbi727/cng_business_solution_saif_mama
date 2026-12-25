<?php

namespace App\Actions\Expenses;

use App\Enums\LogAction;
use App\Enums\OperationType;
use App\Enums\PaymentPurpose;
use App\Exceptions\BelowZeroException;
use App\Exceptions\RequestAlreadySavedException;
use App\Models\Expense;
use App\Models\ExpensePayment;
use App\Services\ActivityLogger;
use App\Services\ExpenseCalculator;
use App\Services\LedgerService;
use App\Services\OperationRunner;
use App\Services\PostingService;
use App\Support\BanglaText;
use App\Support\Day;
use App\Support\Money;
use App\Support\PaymentLines;
use App\Support\Typed;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

/**
 * Pays an unpaid bill, all of it or a part.
 */
class PayExpense
{
    public function __construct(
        private OperationRunner $operations,
        private PostingService $posting,
        private LedgerService $ledger,
        private ExpenseCalculator $calculator,
        private ActivityLogger $logger,
    ) {}

    /**
     * @param  array<string, mixed>  $data  date, amount, lines, note
     *
     * @throws BelowZeroException
     * @throws RequestAlreadySavedException
     */
    public function handle(string $requestId, int $expenseId, array $data, bool $acceptBelowZero = false): ExpensePayment
    {
        Gate::authorize('owner');

        return $this->operations->run($requestId, OperationType::ExpensePayment, function () use ($expenseId, $data, $acceptBelowZero): ExpensePayment {
            $expense = Expense::query()->findOrFail($expenseId);
            $clean = $this->validate($data, $expense);
            $payment = new ExpensePayment(['expense_id' => $expense->id, 'created_by' => Auth::id()]);
            $this->posting->apply($clean['date'], $acceptBelowZero, fn () => $this->write($payment, $clean));
            $this->logger->record(LogAction::Created, $payment, 'log.document.created', $payment->logSummary(), [], $payment->logValues());

            return $payment;
        }, ['expense' => $expenseId, ...$data])->subject;
    }

    /**
     * Also used to correct one.
     *
     * @param  array<string, mixed>  $clean  from validate()
     */
    public function write(ExpensePayment $payment, array $clean): void
    {
        $payment->fill(collect($clean)->except('lines')->all())->save();
        $payment->setLines(PaymentPurpose::Payment, $clean['lines']);
        $this->ledger->sync($payment);
        $this->calculator->refuseOverpaid($payment->expense);
    }

    /**
     * @param  array<string, mixed>  $data
     * @param  ExpensePayment|null  $existing  the payment being corrected
     * @return array<string, mixed>
     *
     * @throws ValidationException
     */
    public function validate(array $data, Expense $expense, ?ExpensePayment $existing = null): array
    {
        $expense->refuseIfCancelled();
        $date = Day::parse(Typed::text($data['date'] ?? null));
        $amount = Money::parse(Typed::text($data['amount'] ?? null));
        $note = BanglaText::normalize(Typed::text($data['note'] ?? null)) ?: null;
        $most = Money::add($this->calculator->due($expense), $existing->amount ?? '0');
        $errors = array_filter([
            'date' => Day::problem($date) ?? ($date->lessThan($expense->date) ? __('expenses.before_expense', ['date' => $expense->date->format('d/m/Y')]) : null),
            'amount' => match (true) {
                $amount === null => __('money.wrong_amount'),
                Money::compare($amount, $most) > 0 => __('expenses.above_due', ['due' => Money::format($most)]),
                default => null,
            },
            'note' => mb_strlen((string) $note) > 300 ? __('money.note_too_long') : null,
        ]);

        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }

        return ['date' => $date, 'amount' => $amount, 'note' => $note, 'lines' => PaymentLines::parse($data['lines'] ?? null, $amount, 'lines', $existing?->paymentLines->pluck('money_account_id')->all() ?? [])];
    }
}
