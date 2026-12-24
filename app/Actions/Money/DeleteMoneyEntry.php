<?php

namespace App\Actions\Money;

use App\Enums\LogAction;
use App\Enums\OperationType;
use App\Exceptions\StalePreviewException;
use App\Models\MoneyEntry;
use App\Services\ActivityLogger;
use App\Services\CorrectionService;
use App\Services\PostingService;
use App\Support\CorrectionPreview;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;

/**
 * The entry stays in the table, marked as deleted, and no longer counts anywhere.
 */
class DeleteMoneyEntry
{
    public function __construct(
        private CorrectionService $corrections,
        private PostingService $posting,
        private ActivityLogger $logger,
    ) {}

    public function preview(int $id, string $reason): CorrectionPreview
    {
        Gate::authorize('owner');
        $reason = $this->corrections->reason($reason);

        return $this->corrections->preview(OperationType::Deletion, fn (): MoneyEntry => $this->delete($id, $reason));
    }

    /**
     * @throws StalePreviewException
     */
    public function handle(string $requestId, int $seenOperationId, int $id, string $reason): MoneyEntry
    {
        Gate::authorize('owner');
        $reason = $this->corrections->reason($reason);

        return $this->corrections->commit($requestId, $seenOperationId, OperationType::Deletion, fn (): MoneyEntry => $this->delete($id, $reason))->subject;
    }

    private function delete(int $id, string $reason): MoneyEntry
    {
        $entry = MoneyEntry::query()->findOrFail($id);
        $entry->refuseIfCancelled();
        $entry->fill(['cancelled_at' => now(), 'cancelled_by' => Auth::id(), 'cancel_reason' => $reason]);

        // The preview has already shown any account that goes below zero.
        $this->posting->save($entry, acceptBelowZero: true);
        $this->logger->record(LogAction::Deleted, $entry, 'log.money_entry.deleted', $entry->logSummary(), $entry->logValues(), [], $reason);

        return $entry;
    }
}
