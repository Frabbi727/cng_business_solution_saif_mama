<?php

namespace App\Livewire\Concerns;

use App\Models\Part;
use App\Support\Typed;
use Illuminate\Database\Eloquent\Collection;

/**
 * Products are searched and added to form.items one by one. Pair with <x-part-picker>.
 */
trait PicksParts
{
    public string $partSearch = '';

    /**
     * An empty row for a product that was just picked.
     *
     * @return array<string, string>
     */
    abstract protected function newItem(Part $part): array;

    public function addPart(int $id): void
    {
        $part = Part::query()->offered()->find($id);
        $this->reset('partSearch');

        if ($part !== null && ! in_array($id, $this->pickedIds(), true)) {
            $this->form['items'] = [...array_values((array) ($this->form['items'] ?? [])), $this->newItem($part)];
        }
    }

    public function removeItem(int $index): void
    {
        $items = (array) ($this->form['items'] ?? []);
        unset($items[$index]);
        $this->form['items'] = array_values($items);
    }

    /**
     * @return list<array<string, mixed>>
     */
    protected function typedItems(): array
    {
        return array_values(array_filter((array) ($this->form['items'] ?? []), is_array(...)));
    }

    /**
     * @return list<int>
     */
    private function pickedIds(): array
    {
        $ids = array_map(fn (array $item): string => Typed::text($item['part_id'] ?? null), $this->typedItems());

        return array_map(intval(...), array_values(array_filter($ids, fn (string $id): bool => ctype_digit($id) && strlen($id) < 19)));
    }

    /**
     * The products in the form, and those that fit what is typed in the search box.
     *
     * @return array{picked: Collection<int, Part>, found: Collection<int, Part>}
     */
    protected function partOptions(): array
    {
        return [
            'picked' => Part::query()->with(['brand', 'unit'])->findMany($this->pickedIds())->keyBy('id'),
            'found' => trim($this->partSearch) === '' ? new Collection : Part::query()->offered()->search($this->partSearch)
                ->whereKeyNot($this->pickedIds())->with(['brand', 'unit'])->orderBy('name')->orderBy('id')->limit(8)->get(),
        ];
    }
}
