<?php

namespace App\Livewire\Concerns;

use App\Exceptions\StalePreviewException;
use App\Support\CorrectionPreview;
use Illuminate\Support\Str;
use Livewire\Attributes\Locked;

/**
 * Shows what a correction will change and saves exactly that, once the owner agrees.
 */
trait PreviewsCorrections
{
    /** @var array{balances: list<array<string, string>>, profits: list<array<string, string>>, belowZero: list<string>, closes: list<array<string, string>>, lastOperationId: int}|null */
    #[Locked]
    public ?array $preview = null;

    /** The form as it was previewed. Null when the preview is for a deletion. */
    #[Locked]
    public ?array $previewedForm = null;

    #[Locked]
    public string $previewedReason = '';

    #[Locked]
    public string $correctionId = '';

    #[Locked]
    public bool $previewRefreshed = false;

    /**
     * @param  array<string, mixed>|null  $form  Null to delete.
     */
    abstract protected function runPreview(?array $form, string $reason): CorrectionPreview;

    /**
     * @param  array<string, mixed>|null  $form  Null to delete.
     *
     * @throws StalePreviewException
     */
    abstract protected function runCorrection(string $requestId, int $seenOperationId, ?array $form, string $reason): void;

    /**
     * @param  array<string, mixed>|null  $form
     */
    protected function showPreview(?array $form, string $reason, bool $refreshed = false): void
    {
        $this->closePreview();
        $this->preview = get_object_vars($this->withFormErrors(fn (): CorrectionPreview => $this->runPreview($form, $reason)));
        $this->previewedForm = $form;
        $this->previewedReason = $reason;
        $this->correctionId = (string) Str::uuid();
        $this->previewRefreshed = $refreshed;
    }

    public function closePreview(): void
    {
        $this->reset('preview', 'previewedForm', 'previewedReason', 'correctionId', 'previewRefreshed');
    }

    public function updatedPreviewsCorrections(): void
    {
        $this->closePreview();
    }

    public function confirmPreview(): void
    {
        if ($this->preview === null) {
            return;
        }

        try {
            $this->withFormErrors(function (): void {
                $this->runCorrection($this->correctionId, $this->preview['lastOperationId'], $this->previewedForm, $this->previewedReason);
            });
        } catch (StalePreviewException) {
            $this->showPreview($this->previewedForm, $this->previewedReason, refreshed: true);

            return;
        }

        $this->closePreview();
        $this->corrected();
    }

    /**
     * Runs after a correction is saved.
     */
    abstract protected function corrected(): void;
}
