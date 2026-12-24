<?php

namespace App\Actions\Money;

use App\Enums\LogAction;
use App\Enums\OperationType;
use App\Models\DayClose;
use App\Services\ActivityLogger;
use App\Services\DayCloseService;
use App\Services\LedgerService;
use App\Services\OperationRunner;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

class ReopenDay
{
    public function __construct(
        private OperationRunner $operations,
        private DayCloseService $days,
        private LedgerService $ledger,
        private ActivityLogger $logger,
    ) {}

    /**
     * Open the last closed day again and take back its difference.
     */
    public function handle(string $requestId, int $id): void
    {
        Gate::authorize('owner');

        $this->operations->run($requestId, OperationType::DayReopen, function () use ($id): DayClose {
            $close = DayClose::query()->findOrFail($id);

            if (! $close->is($this->days->latest())) {
                throw ValidationException::withMessages(['item' => __('money.only_last_close')]);
            }

            $close->update(['reopened_at' => now(), 'reopened_by' => Auth::id()]);
            $this->ledger->sync($close);
            $this->logger->record(
                LogAction::DayReopened, $close, 'log.day_close.reopened', ['date' => $close->date->format('d/m/Y')],
                ['counts' => $close->logCounts()],
            );

            return $close;
        });
    }
}
