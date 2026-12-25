<?php

namespace App\Livewire\Concerns;

use App\Enums\PartAdjustmentReason;
use App\Models\Part;
use App\Support\Typed;
use Illuminate\Database\Eloquent\Collection;

/**
 * Chooses the one product of a stock count or damage. Pair with <x-adjustment-fields>.
 */
trait PicksOnePart
{
    public string $partSearch = '';

    public function addPart(int $id): void
    {
        $this->form['part_id'] = (string) $id;
        $this->reset('partSearch');
        $this->resetErrorBag('form.part_id');
    }

    public function changePart(): void
    {
        $this->form['part_id'] = '';
    }

    /**
     * @return array<string, mixed>
     */
    private function onePartOptions(): array
    {
        $id = Typed::text($this->form['part_id'] ?? null);

        return [
            'part' => ctype_digit($id) && strlen($id) < 19 ? Part::query()->with(['brand', 'unit'])->find((int) $id) : null,
            'found' => trim($this->partSearch) === '' ? new Collection
                : Part::query()->offered()->search($this->partSearch)->with(['brand', 'unit'])->orderBy('name')->orderBy('id')->limit(8)->get(),
            'kinds' => collect(PartAdjustmentReason::cases())->mapWithKeys(fn (PartAdjustmentReason $reason): array => [$reason->value => $reason->label()])->all(),
        ];
    }
}
