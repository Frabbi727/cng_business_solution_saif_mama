<?php

namespace App\Actions\Loans;

use App\Enums\LoanEntryType;
use App\Enums\LoanKind;
use App\Enums\LogAction;
use App\Enums\OperationType;
use App\Exceptions\RequestAlreadySavedException;
use App\Models\Loan;
use App\Models\LoanEntry;
use App\Services\ActivityLogger;
use App\Services\OperationRunner;
use App\Services\PostingService;
use App\Support\Day;
use App\Support\Money;
use App\Support\PaymentLines;
use App\Support\Typed;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

class AddLoan
{
    use LogsLoan, ReadsLoan;

    public function __construct(private OperationRunner $operations, private PostingService $posting, private SaveLoanEntry $entries, private ActivityLogger $logger) {}

    /**
     * Save a loan together with the money that came in, or with what is still owed on an older one.
     *
     * @param  array<string, mixed>  $data  the loan, already_running, amount, owed_on, lines, and the plan if there is one
     *
     * @throws RequestAlreadySavedException
     */
    public function handle(string $requestId, array $data): Loan
    {
        Gate::authorize('owner');

        return $this->operations->run($requestId, OperationType::Loan, function () use ($data): Loan {
            $clean = $this->validate($data);
            $loan = Loan::query()->create([...$clean['loan'], 'created_by' => Auth::id()]);
            $plan = $clean['plan'] === null ? null : $loan->plans()->create([...$clean['plan'], 'created_by' => Auth::id()]);
            $this->logger->record(LogAction::Created, $loan, 'log.person.created', ['name' => $loan->name], [], [...$this->planValues($plan), ...$this->loanValues($loan)]);

            $entry = new LoanEntry(['loan_id' => $loan->id, 'type' => $clean['type'], 'created_by' => Auth::id()]);
            // Money only comes in, so no account can go below zero.
            $this->posting->apply($clean['entry']['date'], true, fn () => $this->entries->write($entry, $clean['entry']));
            $this->logger->record(LogAction::Created, $entry, 'log.document.created', $entry->logSummary(), [], $entry->logValues());

            return $loan;
        }, $data)->subject;
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array{loan: array<string, mixed>, plan: ?array<string, mixed>, type: LoanEntryType, entry: array<string, mixed>}
     *
     * @throws ValidationException
     */
    public function validate(array $data): array
    {
        [$loan, $errors] = $this->readLoan($data);
        $type = filter_var($data['already_running'] ?? false, FILTER_VALIDATE_BOOL) ? LoanEntryType::Owed : LoanEntryType::Taken;
        $amount = Money::parse(Typed::text($data['amount'] ?? null));
        $day = $type === LoanEntryType::Owed ? Day::parse(Typed::text($data['owed_on'] ?? null)) : $loan['date'];
        [$plan, $planErrors] = $loan['kind'] === LoanKind::Cc ? [null, []] : $this->readPlan($data, $amount, $loan['interest_rate'], $day);
        $errors += $planErrors + array_filter([
            'amount' => $amount === null ? __('money.wrong_amount') : null,
            'owed_on' => match (true) {
                $type === LoanEntryType::Taken => null,
                $day !== null && $loan['date'] !== null && $day->lessThan($loan['date']) => __('loans.before_loan', ['date' => $loan['date']->format('d/m/Y')]),
                default => Day::problem($day),
            },
        ]);

        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }

        return ['loan' => $loan, 'plan' => $plan, 'type' => $type, 'entry' => [
            'amount' => $amount, 'principal' => $amount, 'interest' => '0.00', 'date' => $day, 'note' => null,
            'lines' => $type === LoanEntryType::Taken ? PaymentLines::parse($data['lines'] ?? null, $amount, 'lines', []) : [],
        ]];
    }
}
