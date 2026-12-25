<?php

namespace App\Actions\Expenses;

use App\Enums\Division;
use App\Enums\LogAction;
use App\Enums\OperationType;
use App\Exceptions\BelowZeroException;
use App\Exceptions\RequestAlreadySavedException;
use App\Models\Expense;
use App\Models\ExpenseCategory;
use App\Models\ExpensePayment;
use App\Models\RecurringExpense;
use App\Models\Staff;
use App\Services\ActivityLogger;
use App\Services\ExpenseCalculator;
use App\Services\LedgerService;
use App\Services\OperationRunner;
use App\Services\PostingService;
use App\Support\BanglaText;
use App\Support\Choice;
use App\Support\Day;
use App\Support\Money;
use App\Support\Month;
use App\Support\PaymentLines;
use App\Support\Typed;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

/**
 * Writes down an expense or a salary, with the money paid for it at once.
 */
class RecordExpense
{
    public function __construct(
        private OperationRunner $operations,
        private PostingService $posting,
        private LedgerService $ledger,
        private ExpenseCalculator $calculator,
        private GiveAdvance $advances,
        private PayExpense $payments,
        private ActivityLogger $logger,
    ) {}

    /**
     * @param  array<string, mixed>  $data  expense_category_id, division, period, amount, staff_id, advance_used, date, pay (all, part or none), paid_now, lines, note
     *
     * @throws BelowZeroException
     * @throws RequestAlreadySavedException
     */
    public function handle(string $requestId, array $data, bool $acceptBelowZero = false, ?RecurringExpense $recurring = null): Expense
    {
        Gate::authorize('owner');

        return $this->operations->run($requestId, OperationType::Expense, function () use ($data, $acceptBelowZero, $recurring): Expense {
            $clean = $this->validate($data, null, $recurring);
            $expense = new Expense(['recurring_expense_id' => $recurring?->id, 'created_by' => Auth::id()]);
            $payment = $clean['payment'] === null ? null : new ExpensePayment(['created_by' => Auth::id()]);

            $this->posting->apply($clean['date'], $acceptBelowZero, function () use ($expense, $payment, $clean): void {
                $this->write($expense, $clean);
                $payment?->fill(['expense_id' => $expense->id]);

                if ($payment !== null) {
                    $this->payments->write($payment, $clean['payment']);
                }
            });

            foreach (array_filter([$expense, $payment]) as $document) {
                $this->logger->record(LogAction::Created, $document, 'log.document.created', $document->logSummary(), [], $document->logValues());
            }

            return $expense;
        }, [...$data, 'recurring' => $recurring?->id])->subject;
    }

    /**
     * Save it, post it, and refuse it when it does not fit what was paid or given ahead. Also used to correct one.
     *
     * @param  array<string, mixed>  $clean  from validate()
     */
    public function write(Expense $expense, array $clean): void
    {
        $staffBefore = $expense->staff_id;
        $expense->fill(collect($clean)->except('payment')->all())->save();
        $this->ledger->sync($expense->load(Expense::entryRelations())->unsetRelation('staff'));
        $this->calculator->refuseOverpaid($expense);
        $this->advances->refuseOverused([$staffBefore, $expense->staff_id]);
    }

    /**
     * @param  array<string, mixed>  $data
     * @param  Expense|null  $existing  the expense being corrected. Its payments are corrected on their own.
     * @return array<string, mixed>
     *
     * @throws ValidationException
     */
    public function validate(array $data, ?Expense $existing = null, ?RecurringExpense $recurring = null): array
    {
        $before = $existing ?? $recurring;
        $period = Month::parse(Typed::text($data['period'] ?? null));
        $day = $existing === null ? Day::parse(Typed::text($data['date'] ?? null)) : null;
        $staffId = Choice::active(Staff::query(), $data['staff_id'] ?? null, $before?->staff_id);
        $typedAdvance = Typed::text($data['advance_used'] ?? null);
        $clean = [
            'expense_category_id' => Choice::active(ExpenseCategory::query(), $data['expense_category_id'] ?? null, $before?->expense_category_id),
            'division' => Division::tryFrom(Typed::text($data['division'] ?? null)),
            'period' => $period,
            'amount' => Money::parse(Typed::text($data['amount'] ?? null)),
            'staff_id' => $staffId,
            'advance_used' => $typedAdvance === '' ? '0.00' : Money::parseOrZero($typedAdvance),
            'note' => BanglaText::normalize(Typed::text($data['note'] ?? null)) ?: null,
        ];
        $firstPayment = $existing?->payments()->standing()->first()?->date;
        $errors = array_filter([
            'expense_category_id' => $clean['expense_category_id'] === null ? __('expenses.choose_name') : null,
            'division' => $clean['division'] === null ? __('expenses.choose_division') : null,
            'period' => match (true) {
                $period === null => __('expenses.choose_month'),
                $period->isAfter(Month::current()) => __('expenses.future_month'),
                $firstPayment !== null && $firstPayment->lessThan($period) => __('expenses.paid_before_month', ['date' => $firstPayment->format('d/m/Y')]),
                default => null,
            },
            'date' => $existing !== null ? null : Day::problem($day) ?? ($period !== null && $day->lessThan($period) ? __('expenses.before_month') : null),
            'amount' => $clean['amount'] === null ? __('money.wrong_amount') : null,
            'staff_id' => $staffId === null && Typed::text($data['staff_id'] ?? null) !== '' ? __('expenses.choose_staff') : null,
            'advance_used' => $this->advanceProblem($clean, $existing),
            'note' => mb_strlen((string) $clean['note']) > 300 ? __('money.note_too_long') : null,
        ]);

        if ($errors === [] && $before !== null && $this->isEntered($recurring->id ?? $existing?->recurring_expense_id, $period, $existing)) {
            $errors['item'] = __('expenses.already_entered', ['month' => $period->format('m/Y')]);
        }

        if ($errors === [] && $existing === null) {
            [$payment, $errors] = $this->payment($data, Money::sub($clean['amount'], $clean['advance_used']), $day);
        }

        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }

        return [...$clean, 'date' => $this->dateIn($period, array_filter([$day, $existing?->date, $firstPayment])), 'payment' => $payment ?? null];
    }

    /**
     * @param  array<string, mixed>  $clean
     */
    private function advanceProblem(array $clean, ?Expense $existing): ?string
    {
        $advance = $clean['advance_used'];

        if ($advance === null) {
            return __('money.wrong_amount');
        }

        if (Money::isZero($advance)) {
            return null;
        }

        if ($clean['staff_id'] === null) {
            return __('expenses.advance_needs_staff');
        }

        $own = $existing?->staff_id === $clean['staff_id'] ? $existing->advance_used : '0';
        $open = Money::add($this->ledger->staffBalances([$clean['staff_id']])[$clean['staff_id']], $own);

        return match (true) {
            Money::compare($advance, $open) > 0 => __('expenses.advance_above_open', ['open' => Money::format($open)]),
            $clean['amount'] !== null && Money::compare($advance, $clean['amount']) > 0 => __('expenses.advance_above_amount'),
            default => null,
        };
    }

    /**
     * The money paid together with a new expense.
     *
     * @param  array<string, mixed>  $data
     * @return array{?array<string, mixed>, array<string, string>} the payment, and messages
     */
    private function payment(array $data, string $payable, CarbonImmutable $day): array
    {
        $paid = match (Typed::text($data['pay'] ?? null)) {
            'all' => $payable,
            'none' => '0.00',
            'part' => Money::parse(Typed::text($data['paid_now'] ?? null)),
            default => false,
        };

        return match (true) {
            $paid === false => [null, ['pay' => __('expenses.choose_pay')]],
            $paid === null => [null, ['paid_now' => __('money.wrong_amount')]],
            Money::compare($paid, $payable) > 0 => [null, ['paid_now' => __('expenses.above_due', ['due' => Money::format($payable)])]],
            Money::isZero($paid) => [null, []],
            default => [['date' => $day, 'amount' => $paid, 'note' => null, 'lines' => PaymentLines::parse($data['lines'] ?? null, $paid, 'lines')], []],
        };
    }

    private function isEntered(?int $recurringId, CarbonImmutable $period, ?Expense $except): bool
    {
        return $recurringId !== null && Expense::query()->standing()->where('recurring_expense_id', $recurringId)->where('period', $period->toDateString())->whereKeyNot($except->id ?? 0)->exists();
    }

    /**
     * An expense counts in its own month: on the first of these days that is inside it, otherwise on its last day so far.
     *
     * @param  array<CarbonImmutable>  $days
     */
    private function dateIn(CarbonImmutable $period, array $days): CarbonImmutable
    {
        foreach ($days as $day) {
            if ($day->isSameMonth($period)) {
                return CarbonImmutable::parse($day);
            }
        }

        return CarbonImmutable::today()->min($period->endOfMonth()->startOfDay());
    }
}
