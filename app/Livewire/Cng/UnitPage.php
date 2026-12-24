<?php

namespace App\Livewire\Cng;

use App\Actions\Cng\AddUnitCost;
use App\Livewire\Concerns\HasPaymentLines;
use App\Livewire\Concerns\SavesOnce;
use App\Models\CngUnit;
use App\Models\CngUnitCost;
use App\Support\Money;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Locked;
use Livewire\Component;

class UnitPage extends Component
{
    use HasPaymentLines, SavesOnce;

    #[Locked]
    public int $unitId;

    /** @var array<string, mixed> */
    public array $form = [];

    public function mount(CngUnit $cngUnit): void
    {
        $this->unitId = $cngUnit->id;

        if (Gate::allows('owner')) {
            $this->start();
        }
    }

    private function start(): void
    {
        $this->startRequest();
        $this->form = ['date' => today()->toDateString(), 'name' => '', 'amount' => '', 'note' => '', 'lines' => $this->firstLine()];
    }

    protected function lineFields(): array
    {
        return ['lines'];
    }

    public function save(): void
    {
        Gate::authorize('owner');
        $data = $this->withFormErrors(fn (): array => app(AddUnitCost::class)->validate($this->form, CngUnit::query()->findOrFail($this->unitId)));
        $this->askToConfirm(__('cng.confirm_cost', ['name' => $data['name'], 'amount' => Money::format($data['amount'])]), 'store', [$this->requestId, $this->form]);
    }

    /**
     * @param  array<string, mixed>  $form
     */
    protected function store(string $requestId, array $form, bool $acceptBelowZero = false): void
    {
        $cost = $this->saveOnce(fn (): CngUnitCost => app(AddUnitCost::class)->handle($requestId, $this->unitId, $form, $acceptBelowZero), 'store', [$requestId, $form, true]);

        if ($cost !== null) {
            $this->start();
            $this->notify(__('settings.saved'));
        }
    }

    public function render(): View
    {
        $isOwner = Gate::allows('owner');
        $unit = CngUnit::query()->with(['brand', 'cngModel', 'color', 'contracts' => fn ($query) => $query->with('customer')->standing()->orderBy('sequence')])->findOrFail($this->unitId);

        return view('livewire.cng.unit-page', [
            'unit' => $isOwner ? $unit->load(['purchase.supplier', 'costs' => fn ($query) => $query->orderBy('sequence')]) : $unit,
            'isOwner' => $isOwner,
            'accounts' => $isOwner ? $this->moneyAccounts() : [],
        ])->title($unit->name());
    }
}
