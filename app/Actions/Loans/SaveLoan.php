<?php

namespace App\Actions\Loans;

use App\Enums\LoanKind;
use App\Enums\LogAction;
use App\Models\Loan;
use App\Services\ActivityLogger;
use App\Services\OperationRunner;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

class SaveLoan
{
    use LogsLoan, ReadsLoan;

    public function __construct(private ActivityLogger $logger) {}

    /**
     * Change what is written about a loan. No money moves.
     *
     * @param  array<string, mixed>  $data  name, lender, kind, date, approved_amount, interest_rate, reference, end_date, note
     */
    public function handle(array $data, int $id): Loan
    {
        Gate::authorize('owner');

        return DB::transaction(function () use ($data, $id): Loan {
            OperationRunner::lock();
            $loan = Loan::query()->listed()->findOrFail($id);
            $clean = $this->validate($loan, $data);
            $before = $this->loanValues($loan);
            $loan->fill([...$clean, ...($clean['kind'] === LoanKind::Cc ? [] : ['closed_at' => null])])->save();
            $after = $this->loanValues($loan);

            if ($before !== $after) {
                $this->logger->record(LogAction::Updated, $loan, 'log.person.updated', ['name' => $loan->name], array_diff_assoc($before, $after), array_diff_assoc($after, $before));
            }

            return $loan;
        });
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     *
     * @throws ValidationException
     */
    public function validate(Loan $loan, array $data): array
    {
        [$clean, $errors] = $this->readLoan($data);
        $first = $loan->standingEntries->first()?->date;
        $errors += array_filter([
            'date' => $first !== null && $clean['date'] !== null && $clean['date']->greaterThan($first) ? __('loans.after_first_entry', ['date' => $first->format('d/m/Y')]) : null,
            'kind' => $clean['kind'] === LoanKind::Cc && ! $loan->isCc() && $loan->plan !== null ? __('loans.cc_has_no_plan') : null,
        ]);

        return $errors === [] ? $clean : throw ValidationException::withMessages($errors);
    }
}
