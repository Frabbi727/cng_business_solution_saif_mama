<?php

namespace App\Livewire\Parts;

use App\Actions\Parts\WaivePartSale;
use App\Livewire\Concerns\SavesOnce;
use App\Models\BakiEvent;
use App\Models\PartReturn;
use App\Models\PartSale;
use App\Models\PartSaleWaiver;
use App\Services\DayCloseService;
use App\Services\PartSaleCalculator;
use App\Support\Money;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Locked;
use Livewire\Component;

class SalePage extends Component
{
    use SavesOnce;

    #[Locked]
    public int $saleId;

    public function mount(PartSale $partSale): void
    {
        $this->saleId = $partSale->id;
    }

    /** Whether the owner is filling in a maf. */
    #[Locked]
    public bool $isForgiving = false;

    /** @var array<string, mixed> */
    public array $form = [];

    public function startMaf(): void
    {
        Gate::authorize('owner');
        $this->stop();
        $this->startRequest();
        $this->isForgiving = true;
        $this->form = ['date' => today()->toDateString(), 'amount' => '', 'reason' => ''];
    }

    public function stop(): void
    {
        $this->cancelConfirmation();
        $this->resetErrorBag();
        $this->reset('isForgiving', 'form');
    }

    public function save(): void
    {
        Gate::authorize('owner');
        $data = $this->withFormErrors(fn (): array => app(WaivePartSale::class)->validate($this->form, PartSale::query()->findOrFail($this->saleId)));

        $this->askToConfirm(implode(' ', array_filter([
            app(DayCloseService::class)->isClosed($data['date']) ? __('money.missed_before_count') : null,
            __('cng.confirm_waive', ['amount' => Money::format($data['amount'])]),
        ])), 'store', [$this->requestId, $this->form]);
    }

    /**
     * @param  array<string, mixed>  $form
     */
    protected function store(string $requestId, array $form): void
    {
        $waiver = $this->saveOnce(fn (): PartSaleWaiver => app(WaivePartSale::class)->handle($requestId, $this->saleId, $form), 'store', [$requestId, $form]);

        if ($waiver !== null) {
            $this->stop();
            $this->notify(__('settings.saved'));
        }
    }

    public function render(PartSaleCalculator $calculator): View
    {
        $sale = PartSale::query()->with(['customer', 'items.part.brand', 'items.part.unit', 'charges', 'creator', 'canceller'])->findOrFail($this->saleId);
        $sums = $calculator->sums([$sale->id])[$sale->id];
        $events = $sale->events();
        // Goods that came back into stock did not cost anything in the end.
        $costBack = Money::sum($events->whereInstanceOf(PartReturn::class)->reject(fn (PartReturn $return): bool => $return->isCancelled())->map(fn (PartReturn $return): string => $return->costBack()));
        $cost = Gate::allows('owner') ? Money::sub(Money::sum($sale->items->pluck('cost_total')), $costBack) : null;

        return view('livewire.parts.sale-page', [
            'sale' => $sale,
            'sums' => $sums,
            'events' => $events->when($cost === null, fn ($events) => $events->reject(fn (BakiEvent $event): bool => $event->isCancelled())),
            'cost' => $cost,
            'profit' => $cost === null ? null : Money::sub(Money::sub($sale->total, $sums['returned']), $cost),
        ])->title($sale->sale_no)->layoutData(['heading' => __('menu.parts_sales'), 'back' => route('parts.sales')]);
    }
}
