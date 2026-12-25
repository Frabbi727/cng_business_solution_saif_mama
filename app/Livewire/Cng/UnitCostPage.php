<?php

namespace App\Livewire\Cng;

use App\Actions\Cng\AddUnitCosts;
use App\Enums\UnitCostType;
use App\Enums\UnitStatus;
use App\Livewire\Concerns\HasPaymentLines;
use App\Livewire\Concerns\OwnerOnly;
use App\Livewire\Concerns\SavesOnce;
use App\Models\CngUnit;
use App\Models\CngUnitCost;
use App\Support\Money;
use App\Support\Typed;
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
        $this->form = [
            'costs' => [$this->emptyCost(UnitCostType::Decoration)],
            'date' => today()->toDateString(), 'note' => '', 'lines' => $this->firstLine(),
        ];
    }

    protected function lineFields(): array
    {
        return ['lines'];
    }

    /**
     * @return array{type: string, name: string, amount: string}
     */
    private function emptyCost(UnitCostType $type): array
    {
        return ['type' => $type->value, 'name' => '', 'amount' => ''];
    }

    /**
     * The next line starts with a kind that is not used yet.
     */
    public function addCost(): void
    {
        $costs = array_values((array) ($this->form['costs'] ?? []));
        $used = array_column($costs, 'type');
        $next = collect(UnitCostType::cases())->first(fn (UnitCostType $type): bool => ! in_array($type->value, $used, true), UnitCostType::Decoration);
        $this->form['costs'] = [...$costs, $this->emptyCost($next)];
    }

    public function removeCost(int $index): void
    {
        $costs = array_values((array) ($this->form['costs'] ?? []));

        if (count($costs) > 1) {
            unset($costs[$index]);
            $this->form['costs'] = array_values($costs);
            $this->resetErrorBag();
        }
    }

    public function save(): void
    {
        $costs = $this->withFormErrors(fn (): array => app(AddUnitCosts::class)->validateAll($this->form, CngUnit::query()->findOrFail($this->unitId)));
        $inWords = array_map(fn (array $cost): string => collect([$cost['type']->label(), $cost['name'], Money::format($cost['amount'])])->filter()->join(' '), $costs);
        $this->askToConfirm(__('cng.confirm_costs', ['costs' => implode(', ', $inWords), 'total' => Money::format(Money::sum(array_column($costs, 'amount')))]), 'store', [$this->requestId, $this->form]);
    }

    /**
     * @param  array<string, mixed>  $form
     */
    protected function store(string $requestId, array $form, bool $acceptBelowZero = false): void
    {
        $cost = $this->saveOnce(fn (): CngUnitCost => app(AddUnitCosts::class)->handle($requestId, $this->unitId, $form, $acceptBelowZero), 'store', [$requestId, $form, true]);

        if ($cost !== null) {
            $this->savedAndOpen('cng.stock.show', $this->unitId);
        }
    }

    /**
     * What is typed so far, all kinds together.
     */
    private function typedTotal(): string
    {
        $costs = array_filter((array) ($this->form['costs'] ?? []), is_array(...));

        return Money::sum(array_map(fn (array $cost): string => Money::parse(Typed::text($cost['amount'] ?? null)) ?? '0.00', array_values($costs)));
    }

    public function render(): View
    {
        return view('livewire.cng.unit-cost-page', [
            'unit' => CngUnit::query()->with(['brand', 'cngModel', 'color'])->findOrFail($this->unitId),
            'accounts' => $this->moneyAccounts(),
            'total' => $this->typedTotal(),
        ])->title(__('cng.add_cost'))->layoutData(['back' => route('cng.stock.show', $this->unitId)]);
    }
}
