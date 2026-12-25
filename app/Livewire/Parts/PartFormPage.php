<?php

namespace App\Livewire\Parts;

use App\Actions\Parts\SavePart;
use App\Livewire\Concerns\ConfirmsActions;
use App\Livewire\Concerns\HasPartForm;
use App\Livewire\Concerns\MapsFormErrors;
use App\Livewire\Concerns\OwnerOnly;
use App\Models\Part;
use App\Support\Quantity;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * Add a product, or change one.
 */
class PartFormPage extends Component
{
    use ConfirmsActions, HasPartForm, MapsFormErrors, OwnerOnly;

    #[Locked]
    public ?int $partId = null;

    public function mount(?Part $part = null): void
    {
        if ($part?->exists) {
            $this->partId = $part->id;
            $this->form = array_map(strval(...), $part->only(array_keys(self::EMPTY_PART)));
            $this->form['min_stock'] = Quantity::format($part->min_stock);
        }
    }

    public function save(bool $addsAnother = false): void
    {
        $clean = $this->withFormErrors(fn (): array => app(SavePart::class)->validate($this->form, $this->partId));
        $this->askToConfirm(__($this->partId === null ? 'people.confirm_add' : 'people.confirm_change', ['name' => $clean['name']]), 'store', [$this->form, $addsAnother]);
    }

    public function saveAndAddAnother(): void
    {
        $this->save(true);
    }

    /**
     * @param  array<string, mixed>  $form
     */
    protected function store(array $form, bool $addsAnother): void
    {
        $part = $this->withFormErrors(fn (): Part => app(SavePart::class)->handle($form, $this->partId));

        if (! $addsAnother) {
            $this->savedAndOpen('parts.stock.show', $part);

            return;
        }

        // Products are often added one after another, so the lists stay as chosen.
        $this->form = [...self::EMPTY_PART, 'category_id' => $form['category_id'], 'brand_id' => $form['brand_id'], 'unit_id' => $form['unit_id']];
        $this->notify(__('settings.saved'));
    }

    public function render(): View
    {
        $back = $this->partId === null ? route('parts.stock') : route('parts.stock.show', $this->partId);

        return view('livewire.parts.part-form-page', [
            'back' => $back,
            'choices' => $this->partChoices($this->partId === null ? null : Part::query()->findOrFail($this->partId)),
        ])->title(__($this->partId === null ? 'parts.add' : 'parts.change'))->layoutData(['back' => $back]);
    }
}
