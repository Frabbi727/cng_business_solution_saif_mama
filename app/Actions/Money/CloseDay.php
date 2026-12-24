<?php

namespace App\Actions\Money;

use App\Enums\LogAction;
use App\Enums\OperationType;
use App\Exceptions\StalePreviewException;
use App\Models\DayClose;
use App\Services\ActivityLogger;
use App\Services\CorrectionService;
use App\Services\DayCloseService;
use App\Services\LedgerService;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;

class CloseDay
{
    public function __construct(
        private CorrectionService $corrections,
        private DayCloseService $days,
        private LedgerService $ledger,
        private ActivityLogger $logger,
    ) {}

    /**
     * @param  array<int|string, mixed>  $counts  typed amounts by money account id
     * @param  int  $seenOperationId  the last operation when the owner saw the differences
     *
     * @throws StalePreviewException
     */
    public function handle(string $requestId, int $seenOperationId, string $date, array $counts): DayClose
    {
        Gate::authorize('owner');

        return $this->corrections->commit($requestId, $seenOperationId, OperationType::DayClose, function () use ($date, $counts): DayClose {
            $rows = $this->days->compare($date, $counts);
            $close = DayClose::query()->create(['date' => $date, 'closed_by' => Auth::id(), 'closed_at' => now()]);
            $close->counts()->createMany(array_map(fn (array $row): array => Arr::except($row, 'name'), $rows));
            $this->ledger->sync($close);
            $this->logger->record(
                LogAction::DayClosed, $close, 'log.day_close.closed', ['date' => $close->date->format('d/m/Y')],
                [], ['date' => $date, 'counts' => $close->logCounts()],
            );

            return $close;
        })->subject;
    }
}
