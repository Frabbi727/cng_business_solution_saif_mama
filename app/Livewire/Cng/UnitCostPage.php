<?php

namespace App\Livewire\Cng;

use App\Actions\Cng\AddUnitCost;
use App\Enums\UnitCostType;
use App\Enums\UnitStatus;
use App\Livewire\Concerns\HasPaymentLines;
use App\Livewire\Concerns\OwnerOnly;
use App\Livewire\Concerns\SavesOnce;
use App\Models\CngUnit;
use App\Models\CngUnitCost;
use App\Support\Money;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Locked;
use Livewire\Component;

class UnitCostPage extends Component
{
    use HasPaymentLines, OwnerOnly, SavesOnce;

    #[Locked]
    public int $unitId;

    /** @var array<string, mixed> */
    public array $form = [];

    public function mount(CngUnit $cngUnit): void
    {
        abort_unless($cngUnit->status === UnitStatus::InStock, 404);
        $this->unitId = $cngUnit->id;
        $this->startRequest();
        $this->form = ['type' => UnitCostType::Decoration->value, 'date' => today()->toDateString(), 'name' => '', 'amount' => '', 'note' => '', 'lines' => $this->firstLine()];
    }

    protected function lineFields(): array
    {
        return ['lines'];
    }

    public function save(): void
    {
        $data = $this->withFormErrors(fn (): array => app(AddUnitCost::class)->validate($this->form, CngUnit::query()->findOrFail($this->unitId)));
        $this->askToConfirm(__('cng.confirm_cost', ['name' => collect([$data['type']->label(), $data['name']])->filter()->join(', '), 'amount' => Money::format($data['amount'])]), 'store', [$this->requestId, $this->form]);
    }

    /**
     * @param  array<string, mixed>  $form
     */
    protected function store(string $requestId, array $form, bool $acceptBelowZero = false): void
    {
        $cost = $this->saveOnce(fn (): CngUnitCost => app(AddUnitCost::class)->handle($requestId, $this->unitId, $form, $acceptBelowZero), 'store', [$requestId, $form, true]);

        if ($cost !== null) {
            $this->savedAndOpen('cng.stock.show', $this->unitId);
        }
    }

    public function render(): View
    {
        return view('livewire.cng.unit-cost-page', [
            'unit' => CngUnit::query()->with(['brand', 'cngModel', 'color'])->findOrFail($this->unitId),
            'accounts' => $this->moneyAccounts(),
        ])->title(__('cng.add_cost'))->layoutData(['back' => route('cng.stock.show', $this->unitId)]);
    }
}
