<?php

namespace App\Actions\Loans;

use App\Enums\LogAction;
use App\Models\Loan;
use App\Services\ActivityLogger;
use App\Services\OperationRunner;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

class DeleteLoan
{
    use LogsLoan;

    public function __construct(private ActivityLogger $logger) {}

    /**
     * Take a loan off the list. Its deleted entries stay in the books, so the row stays too.
     *
     * @throws ValidationException when an entry on it still counts
     */
    public function handle(int $id): void
    {
        Gate::authorize('owner');

        DB::transaction(function () use ($id): void {
            OperationRunner::lock();
            $loan = Loan::query()->listed()->findOrFail($id);

            if ($loan->standingEntries->isNotEmpty()) {
                throw ValidationException::withMessages(['item' => __('loans.delete_entries_first')]);
            }

            $loan->update(['deleted_at' => now()]);
            $this->logger->record(LogAction::Deleted, $loan, 'log.person.deleted', ['name' => $loan->name], $this->loanValues($loan));
        });
    }
}
