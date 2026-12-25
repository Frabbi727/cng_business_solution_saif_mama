<?php

namespace App\Livewire\Parts;

use App\Actions\Parts\AdjustStock;
use App\Enums\PartAdjustmentReason;
use App\Livewire\Concerns\OwnerOnly;
use App\Livewire\Concerns\PicksOnePart;
use App\Livewire\Concerns\SavesOnce;
use App\Livewire\Concerns\WithFilters;
use App\Models\Part;
use App\Models\PartAdjustment;
use App\Services\DayCloseService;
use App\Support\Quantity;
use Illuminate\Contracts\View\View;
use Livewire\Component;

class CountPage extends Component
{
    use OwnerOnly, PicksOnePart, SavesOnce, WithFilters;

    /** @var array<string, mixed> */
    public array $form = [];

    public function mount(?string $part = null): void
    {
        $this->empty();
        $part ??= request()->query('part');

        if (is_string($part) && ctype_digit($part) && strlen($part) < 19) {
            $this->addPart((int) $part);
        }
    }

    private function empty(): void
    {
        $this->startRequest();
        $this->form = ['date' => today()->toDateString(), 'part_id' => '', 'kind' => PartAdjustmentReason::Count->value, 'qty' => '', 'note' => ''];
    }

    public function save(): void
    {
        $data = $this->withFormErrors(fn (): array => app(AdjustStock::class)->validate($this->form));
        $part = Part::query()->with('unit')->findOrFail($data['part_id']);
        $words = [
            'part' => $part->fullName(), 'unit' => $part->unit->name, 'stock' => Quantity::format($part->qty_on_hand),
            'qty' => Quantity::format($data['counted_qty'] ?? ltrim($data['qty_change'], '-')),
        ];

        $this->askToConfirm(implode(' ', array_filter([
            app(DayCloseService::class)->isClosed($data['date']) ? __('money.missed_before_count') : null,
            __($data['reason'] === PartAdjustmentReason::Count ? 'parts.confirm_count' : 'parts.confirm_damage', $words),
        ])), 'store', [$this->requestId, $this->form]);
    }

    /**
     * @param  array<string, mixed>  $form
     */
    protected function store(string $requestId, array $form): void
    {
        $adjustment = $this->saveOnce(fn (): PartAdjustment => app(AdjustStock::class)->handle($requestId, $form), 'store', [$requestId, $form]);

        if ($adjustment !== null) {
            $this->empty();
            $this->notify(__('settings.saved'));
        }
    }

    public function render(): View
    {
        $adjustments = PartAdjustment::query()->standing()->with(['part.brand', 'part.unit']);
        $this->filterDates($adjustments, 'date');

        return view('livewire.parts.count-page', [...$this->onePartOptions(), 'adjustments' => $this->page($adjustments, 'date')])->title(__('menu.parts_count'));
    }
}
