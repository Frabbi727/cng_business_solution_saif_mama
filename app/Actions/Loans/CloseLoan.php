<?php

namespace App\Actions\Loans;

use App\Enums\LogAction;
use App\Models\Loan;
use App\Services\ActivityLogger;
use App\Services\LoanCalculator;
use App\Services\OperationRunner;
use App\Support\Money;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

class CloseLoan
{
    public function __construct(private LoanCalculator $calculator, private ActivityLogger $logger) {}

    /**
     * Close a CC that will not be used any more, or open it again.
     *
     * @throws ValidationException when money is still owed
     */
    public function handle(int $id, bool $close): void
    {
        Gate::authorize('owner');

        DB::transaction(function () use ($id, $close): void {
            OperationRunner::lock();
            $loan = Loan::query()->listed()->findOrFail($id);

            if (! $loan->isCc() || ($close && ! Money::isZero($this->calculator->details($loan)['owed']))) {
                throw ValidationException::withMessages(['item' => __('loans.close_at_zero')]);
            }

            if (($loan->closed_at !== null) === $close) {
                return;
            }

            $loan->update(['closed_at' => $close ? now() : null]);
            $this->logger->record(LogAction::Updated, $loan, $close ? 'log.loan.closed' : 'log.loan.opened', ['name' => $loan->name]);
        });
    }
}
