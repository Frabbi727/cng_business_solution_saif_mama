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
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

class CorrectMoneyEntry
{
    public function __construct(
        private CorrectionService $corrections,
        private RecordMoneyEntry $recorder,
        private PostingService $posting,
        private ActivityLogger $logger,
    ) {}

    /**
     * @param  array<string, mixed>  $data  The whole entry as it should be. The type stays as it was.
     */
    public function preview(int $id, array $data, string $reason): CorrectionPreview
    {
        Gate::authorize('owner');
        $reason = $this->corrections->reason($reason);

        return $this->corrections->preview(OperationType::Correction, fn (): MoneyEntry => $this->correct($id, $data, $reason));
    }

    /**
     * @param  array<string, mixed>  $data
     *
     * @throws StalePreviewException
     */
    public function handle(string $requestId, int $seenOperationId, int $id, array $data, string $reason): MoneyEntry
    {
        Gate::authorize('owner');
        $reason = $this->corrections->reason($reason);

        return $this->corrections->commit($requestId, $seenOperationId, OperationType::Correction, fn (): MoneyEntry => $this->correct($id, $data, $reason))->subject;
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function correct(int $id, array $data, string $reason): MoneyEntry
    {
        $entry = MoneyEntry::query()->findOrFail($id);
        $entry->refuseIfCancelled();
        $before = $entry->logValues();
        $entry->fill($this->recorder->validate([...$data, 'type' => $entry->type->value], $entry));

        if (! $entry->isDirty()) {
            throw ValidationException::withMessages(['item' => __('money.nothing_changed')]);
        }

        // The preview has already shown any account that goes below zero.
        $this->posting->save($entry, acceptBelowZero: true);

        $after = $entry->logValues();
        $changed = array_filter(array_keys($before + $after), fn (string $field): bool => ($before[$field] ?? null) !== ($after[$field] ?? null));
        $only = fn (array $values): array => array_combine($changed, array_map(fn (string $field): ?string => $values[$field] ?? null, $changed));
        $this->logger->record(LogAction::Updated, $entry, 'log.money_entry.updated', $entry->logSummary(), $only($before), $only($after), $reason);

        return $entry;
    }
}
