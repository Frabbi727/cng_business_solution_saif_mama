<?php

namespace App\Livewire\Concerns;

use App\Actions\DocumentCorrection;
use App\Ledger\Document;
use App\Support\CorrectionPreview;
use App\Support\Typed;
use Illuminate\Database\Eloquent\Model;
use Livewire\Attributes\Locked;

/**
 * The page on which the owner corrects or deletes one document. Pair with <x-correct-document>.
 */
trait EditsDocument
{
    use MapsFormErrors, OwnerOnly, PreviewsCorrections;

    #[Locked]
    public int $documentId;

    /** @var array<string, mixed> */
    public array $form = [];

    /** @var array<string, mixed> the document as it was when the form was filled */
    #[Locked]
    public array $filledWith = [];

    /**
     * The document as it is saved now.
     */
    abstract protected function document(): Model&Document;

    /**
     * @return array<string, mixed>
     */
    abstract protected function fieldsOf(Model&Document $document): array;

    /**
     * @return class-string<DocumentCorrection>
     */
    abstract protected function correction(): string;

    protected function open(int $id): void
    {
        $this->documentId = $id;
        $this->fillForm();
    }

    private function fillForm(): void
    {
        $this->filledWith = $this->fieldsOf($this->document());
        $this->form = [...$this->filledWith, 'reason' => ''];
    }

    protected function takeNewerValues(): bool
    {
        $now = $this->fieldsOf($this->document());

        if ($now === $this->filledWith) {
            return false;
        }

        foreach ($now as $field => $value) {
            if (($this->form[$field] ?? null) == ($this->filledWith[$field] ?? null)) {
                $this->form[$field] = $value;
            }
        }

        $this->filledWith = $now;

        return true;
    }

    public function previewChange(): void
    {
        $this->resetErrorBag();
        $this->showPreview(false, Typed::text($this->form['reason'] ?? null));
    }

    public function previewDelete(): void
    {
        $this->resetErrorBag();
        $this->showPreview(true, Typed::text($this->form['reason'] ?? null));
    }

    protected function runPreview(?array $form, string $reason): CorrectionPreview
    {
        return app($this->correction())->preview($this->documentId, $form, $reason);
    }

    protected function runCorrection(string $requestId, int $seenOperationId, ?array $form, string $reason): void
    {
        app($this->correction())->handle($requestId, $seenOperationId, $this->documentId, $form, $reason);
    }

    protected function corrected(): void
    {
        $this->fillForm();
        $this->dispatch('toast', message: __('settings.saved'));
    }
}
