<?php

namespace App\Actions;

use App\Enums\LogAction;
use App\Enums\OperationType;
use App\Exceptions\StalePreviewException;
use App\Ledger\Document;
use App\Ledger\EntryDraft;
use App\Services\ActivityLogger;
use App\Services\CorrectionService;
use App\Services\LedgerService;
use App\Services\PostingService;
use App\Support\CorrectionPreview;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

/**
 * Lets the owner change or delete one kind of document. Both the preview and the save run the same work.
 */
abstract class DocumentCorrection
{
    public function __construct(
        protected CorrectionService $corrections,
        protected PostingService $posting,
        protected LedgerService $ledger,
        protected ActivityLogger $logger,
    ) {}

    /**
     * @param  array<string, mixed>|null  $data  The whole document as it should be, or null to delete it.
     */
    public function preview(int $id, ?array $data, string $reason): CorrectionPreview
    {
        Gate::authorize('owner');
        $reason = $this->corrections->reason($reason);

        return $this->corrections->preview($this->operation($data), fn (): Model => $this->run($id, $data, $reason));
    }

    /**
     * @param  array<string, mixed>|null  $data
     *
     * @throws StalePreviewException
     */
    public function handle(string $requestId, int $seenOperationId, int $id, ?array $data, string $reason): Model
    {
        Gate::authorize('owner');
        $reason = $this->corrections->reason($reason);

        return $this->corrections->commit($requestId, $seenOperationId, $this->operation($data), fn (): Model => $this->run($id, $data, $reason))->subject;
    }

    /**
     * @param  array<string, mixed>|null  $data
     */
    private function operation(?array $data): OperationType
    {
        return $data === null ? OperationType::Deletion : OperationType::Correction;
    }

    /**
     * @param  array<string, mixed>|null  $data
     */
    private function run(int $id, ?array $data, string $reason): Model
    {
        $document = $this->find($id);
        $document->refuseIfCancelled();
        $before = $document->logValues();
        $entries = $this->signatures($document);
        $clean = $data === null ? null : $this->validate($document, $data);
        $from = $clean === null ? $document->date : CarbonImmutable::parse(min($document->date->toDateString(), $clean['date']->toDateString()));

        // The preview has already shown any account that goes below zero.
        $this->posting->apply($from, true, function () use ($document, $clean, $reason): void {
            if ($clean === null) {
                $document->fill(['cancelled_at' => now(), 'cancelled_by' => Auth::id(), 'cancel_reason' => $reason]);
                $this->delete($document, $reason);
            } else {
                $this->change($document, $clean);
            }
        });

        if ($clean === null) {
            $this->logger->record(LogAction::Deleted, $document, 'log.document.deleted', $document->logSummary(), $before, [], $reason);

            return $document;
        }

        $after = $document->logValues();

        if ($before === $after && $entries === $this->signatures($document)) {
            throw ValidationException::withMessages(['item' => __('money.nothing_changed')]);
        }

        $changed = array_filter(array_keys($before + $after), fn (string $field): bool => ($before[$field] ?? null) !== ($after[$field] ?? null));
        $only = fn (array $values): array => array_combine($changed, array_map(fn (string $field): ?string => $values[$field] ?? null, $changed));
        $this->logger->record(LogAction::Updated, $document, 'log.document.updated', $document->logSummary(), $only($before), $only($after), $reason);

        return $document;
    }

    /**
     * @return list<string>
     */
    private function signatures(Document $document): array
    {
        return array_map(fn (EntryDraft $draft): string => $draft->signature(), $document->entryDrafts());
    }

    abstract protected function find(int $id): Model&Document;

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed> clean values, with the new "date"
     *
     * @throws ValidationException
     */
    abstract protected function validate(Model&Document $document, array $data): array;

    /**
     * Save the new values, post them, and bring everything that depends on them up to date.
     *
     * @param  array<string, mixed>  $clean
     */
    abstract protected function change(Model&Document $document, array $clean): void;

    /**
     * The document is already marked as deleted, but not saved yet.
     */
    abstract protected function delete(Model&Document $document, string $reason): void;
}
