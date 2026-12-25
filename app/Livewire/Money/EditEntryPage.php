<?php

namespace App\Livewire\Money;

use App\Actions\Money\CorrectMoneyEntry;
use App\Actions\Money\DeleteMoneyEntry;
use App\Enums\MoneyEntryType;
use App\Livewire\Concerns\MapsFormErrors;
use App\Livewire\Concerns\OwnerOnly;
use App\Livewire\Concerns\PreviewsCorrections;
use App\Models\MoneyAccount;
use App\Models\MoneyEntry;
use App\Support\CorrectionPreview;
use App\Support\Money;
use App\Support\Typed;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Locked;
use Livewire\Component;

class EditEntryPage extends Component
{
    use MapsFormErrors, OwnerOnly, PreviewsCorrections;

    #[Locked]
    public int $entryId;

    /** @var array<string, mixed> */
    public array $form = [];

    /** @var array<string, string> the entry as it was when the form was filled */
    #[Locked]
    public array $filledWith = [];

    public function mount(MoneyEntry $moneyEntry): void
    {
        $this->entryId = $moneyEntry->id;
        $this->fillForm($moneyEntry);
    }

    private function fillForm(MoneyEntry $entry): void
    {
        $this->filledWith = $this->fieldsOf($entry);
        $this->form = [...$this->filledWith, 'reason' => ''];
    }

    /**
     * @return array<string, string>
     */
    private function fieldsOf(MoneyEntry $entry): array
    {
        return [
            'date' => $entry->date->toDateString(),
            'money_account_id' => (string) $entry->money_account_id,
            'to_money_account_id' => (string) $entry->to_money_account_id,
            'amount' => $entry->amount,
            'fee' => Money::isZero($entry->fee) ? '' : $entry->fee,
            'note' => (string) $entry->note,
        ];
    }

    protected function takeNewerValues(): bool
    {
        $now = $this->fieldsOf(MoneyEntry::query()->findOrFail($this->entryId));

        if ($now === $this->filledWith) {
            return false;
        }

        foreach ($now as $field => $value) {
            if (($this->form[$field] ?? null) === $this->filledWith[$field]) {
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
        return $form === null
            ? app(DeleteMoneyEntry::class)->preview($this->entryId, $reason)
            : app(CorrectMoneyEntry::class)->preview($this->entryId, $form, $reason);
    }

    protected function runCorrection(string $requestId, int $seenOperationId, ?array $form, string $reason): void
    {
        $form === null
            ? app(DeleteMoneyEntry::class)->handle($requestId, $seenOperationId, $this->entryId, $reason)
            : app(CorrectMoneyEntry::class)->handle($requestId, $seenOperationId, $this->entryId, $form, $reason);
    }

    protected function corrected(): void
    {
        $this->fillForm(MoneyEntry::query()->findOrFail($this->entryId));
        $this->dispatch('toast', message: __('settings.saved'));
    }

    public function render(): View
    {
        $entry = MoneyEntry::query()->with(['moneyAccount', 'toMoneyAccount', 'creator', 'canceller'])->findOrFail($this->entryId);

        return view('livewire.money.edit-entry-page', [
            'entry' => $entry,
            'isTransfer' => $entry->type === MoneyEntryType::Transfer,
            'accounts' => MoneyAccount::query()
                ->where(fn ($query) => $query->where('is_active', true)->orWhereKey(array_filter([$entry->money_account_id, $entry->to_money_account_id])))
                ->orderBy('id')->pluck('name', 'id')->all(),
        ])->title(__('money.correct_entry'))->layoutData(['back' => route('money.entries')]);
    }
}
