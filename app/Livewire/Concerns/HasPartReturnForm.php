<?php

namespace App\Livewire\Concerns;

use App\Actions\Parts\ReturnParts;
use App\Models\ActivityLog;
use App\Models\Part;
use App\Models\PartReturn;
use App\Models\PartSale;
use App\Services\ProductHistory;
use App\Support\Money;
use App\Support\Quantity;
use App\Support\Typed;

/**
 * The boxes of a parts return, for a new one and for correcting one.
 */
trait HasPartReturnForm
{
    use HasPaymentLines, PicksParts;

    /**
     * The bill the goods were sold on, or null when they were sold before the app.
     */
    abstract protected function returnedSale(): ?PartSale;

    /**
     * The return being corrected.
     */
    protected function existingReturn(): ?PartReturn
    {
        return null;
    }

    protected function lineFields(): array
    {
        return ['lines'];
    }

    protected function newItem(Part $part): array
    {
        return ['part_id' => (string) $part->id, 'qty' => '', 'value' => '', 'back_to_stock' => '1'];
    }

    /**
     * A new quantity suggests its value again. The owner can still change it.
     */
    public function updatedForm(mixed $typed, ?string $key = null): void
    {
        if (preg_match('/^items\.(\d+)\.qty$/', (string) $key, $match) !== 1) {
            return;
        }

        $item = $this->form['items'][$match[1]] ?? [];
        $qty = Quantity::parse(Typed::text($typed));
        $this->form['items'][$match[1]]['value'] = $qty === null ? ''
            : (string) app(ReturnParts::class)->suggestedValue($this->returnedSale(), (int) Typed::text($item['part_id'] ?? null), $qty, $this->existingReturn());
    }

    /**
     * @return array<string, mixed>
     */
    private function partReturnOptions(): array
    {
        $sale = $this->returnedSale();
        $value = Money::sum(array_map(fn (array $item): string => Money::parse(Typed::text($item['value'] ?? null)) ?? '0.00', $this->typedItems()));

        return [
            ...$this->partOptions(),
            'sale' => $sale,
            'earlierPrices' => $sale !== null ? [] : Part::query()->findMany($this->pickedIds())->mapWithKeys(fn (Part $part): array => [
                $part->id => app(ProductHistory::class)->earlierPrices($part)->map(fn (ActivityLog $log): string => __('parts.price_until', [
                    'amount' => Money::format($log->old_values['sale_price']), 'date' => $log->created_at->format('d/m/Y'),
                ]))->join(', '),
            ])->all(),
            'value' => $value,
            'refund' => app(ReturnParts::class)->outcome($sale, $value, $this->existingReturn())['refund'],
            'returned' => $sale === null ? [] : app(ReturnParts::class)->returnedQty($sale, $this->existingReturn()),
        ];
    }
}
