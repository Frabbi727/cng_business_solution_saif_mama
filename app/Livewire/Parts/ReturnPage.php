<?php

namespace App\Livewire\Parts;

use App\Actions\Parts\ReturnParts;
use App\Livewire\Concerns\HasPartReturnForm;
use App\Livewire\Concerns\OwnerOnly;
use App\Livewire\Concerns\SavesOnce;
use App\Livewire\Concerns\WithFilters;
use App\Models\PartReturn;
use App\Models\PartSale;
use App\Models\PartSaleItem;
use App\Services\DayCloseService;
use App\Support\Money;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Collection;
use Livewire\Attributes\Locked;
use Livewire\Component;

class ReturnPage extends Component
{
    use HasPartReturnForm, OwnerOnly, SavesOnce, WithFilters;

    public string $saleSearch = '';

    #[Locked]
    public ?int $saleId = null;

    /** Whether there is something to fill in. */
    #[Locked]
    public bool $isStarted = false;

    /** @var array<string, mixed> */
    public array $form = [];

    public function mount(?string $sale = null): void
    {
        $sale ??= request()->query('sale');

        if (is_string($sale) && ctype_digit($sale) && strlen($sale) < 19) {
            $this->chooseSale((int) $sale);
        }
    }

    public function chooseSale(int $id): void
    {
        $sale = PartSale::query()->standing()->with('items.part')->find($id);

        if ($sale === null) {
            return;
        }

        $returned = app(ReturnParts::class)->returnedQty($sale);
        $this->start($sale->id, $sale->items->filter(fn (PartSaleItem $item): bool => bccomp($item->qty, $returned[$item->part_id] ?? '0', 3) > 0)
            ->map(fn (PartSaleItem $item): array => $this->newItem($item->part))->values()->all());
    }

    /**
     * The goods were sold before the app was used.
     */
    public function withoutSale(): void
    {
        $this->start(null, []);
    }

    public function stop(): void
    {
        $this->cancelConfirmation();
        $this->resetErrorBag();
        $this->reset('saleId', 'isStarted', 'form', 'saleSearch');
    }

    /**
     * @param  list<array<string, string>>  $items
     */
    private function start(?int $saleId, array $items): void
    {
        $this->stop();
        $this->startRequest();
        $this->saleId = $saleId;
        $this->isStarted = true;
        $this->form = ['date' => today()->toDateString(), 'items' => $items, 'lines' => $this->firstLine(), 'note' => ''];
    }

    protected function returnedSale(): ?PartSale
    {
        return $this->saleId === null ? null : PartSale::query()->with(['customer', 'items.part.unit'])->findOrFail($this->saleId);
    }

    public function save(): void
    {
        $form = [...$this->form, 'part_sale_id' => (string) $this->saleId];
        $data = $this->withFormErrors(fn (): array => app(ReturnParts::class)->validate($form));
        $words = ['value' => Money::format($data['value']), 'refund' => Money::format($data['refund'])];

        $this->askToConfirm(implode(' ', array_filter([
            app(DayCloseService::class)->isClosed($data['date']) ? __('money.missed_before_count') : null,
            __(Money::isZero($data['refund']) ? 'parts.confirm_return' : 'parts.confirm_return_refund', $words),
        ])), 'store', [$this->requestId, $form]);
    }

    /**
     * @param  array<string, mixed>  $form
     */
    protected function store(string $requestId, array $form, bool $acceptBelowZero = false): void
    {
        $return = $this->saveOnce(fn (): PartReturn => app(ReturnParts::class)->handle($requestId, $form, $acceptBelowZero), 'store', [$requestId, $form, true]);

        if ($return !== null) {
            $this->stop();
            $this->notify(__('settings.saved'));
        }
    }

    public function render(): View
    {
        $returns = PartReturn::query()->standing()->with(['partSale.customer', 'items.part.brand', 'items.part.unit']);
        $this->filterDates($returns, 'date');

        return view('livewire.parts.return-page', [
            ...($this->isStarted ? $this->partReturnOptions() : []),
            'sales' => $this->isStarted || trim($this->saleSearch) === '' ? new Collection
                : PartSale::query()->standing()->search($this->saleSearch)->with('customer')->orderByDesc('date')->orderByDesc('id')->limit(8)->get(),
            'accounts' => $this->moneyAccounts(),
            'returns' => $this->page($returns, 'date'),
        ])->title(__('menu.parts_returns'));
    }
}
