<?php

namespace App\Actions\Loans;

use App\Enums\LoanEntryType;
use App\Enums\LogAction;
use App\Enums\OperationType;
use App\Exceptions\RequestAlreadySavedException;
use App\Models\Loan;
use App\Services\ActivityLogger;
use App\Services\LoanCalculator;
use App\Services\OperationRunner;
use App\Support\Money;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

class ChangeLoanPlan
{
    use LogsLoan, ReadsLoan;

    public function __construct(private OperationRunner $operations, private LoanCalculator $calculator, private ActivityLogger $logger) {}

    /**
     * Start a new plan from what is owed now. The old one stays in the history.
     *
     * @param  array<string, mixed>  $data  installments, installment_amount, every_months, first_due_date, interest_rate
     *
     * @throws RequestAlreadySavedException
     */
    public function handle(string $requestId, int $loanId, array $data): Loan
    {
        Gate::authorize('owner');

        return $this->operations->run($requestId, OperationType::LoanPlan, function () use ($loanId, $data): Loan {
            $loan = Loan::query()->listed()->findOrFail($loanId);
            $plan = $this->validate($loan, $data);
            $before = $this->planValues($loan->plan);
            $loan->update(['interest_rate' => $plan['interest_rate']]);
            $after = $this->planValues($loan->plans()->create([...$plan, 'created_by' => Auth::id()]));
            $this->logger->record(LogAction::Updated, $loan, 'log.loan.planned', ['name' => $loan->name], $before, $after);

            return $loan;
        }, [...$data, 'loan_id' => $loanId])->subject;
    }

    /**
     * Payments from this day on count for the new plan, so it is after the last one.
     */
    public function startsOn(Loan $loan): CarbonImmutable
    {
        $lastPaid = $loan->standingEntries->where('type', LoanEntryType::Repaid)->last()?->date;

        return $lastPaid !== null && $lastPaid->isToday() ? today()->addDay()->toImmutable() : today()->toImmutable();
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     *
     * @throws ValidationException
     */
    public function validate(Loan $loan, array $data): array
    {
        $owed = $this->calculator->details($loan)['owed'];

        if ($loan->isCc() || Money::isZero($owed)) {
            throw ValidationException::withMessages(['item' => __($loan->isCc() ? 'loans.cc_has_no_plan' : 'loans.nothing_owed')]);
        }

        [$rate, $rateProblem] = $this->readRate($data);
        [$plan, $errors] = $this->readPlan($data, $owed, $rate, $this->startsOn($loan));
        $errors += array_filter(['interest_rate' => $rateProblem, 'installments' => $plan === null && $errors === [] ? __('loans.wrong_installments', ['most' => self::MOST_INSTALLMENTS]) : null]);

        return $errors === [] ? $plan : throw ValidationException::withMessages($errors);
    }
}
