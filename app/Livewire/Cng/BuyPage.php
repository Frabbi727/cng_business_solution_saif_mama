<?php

namespace App\Livewire\Cng;

use App\Actions\Cng\BuyCng;
use App\Livewire\Concerns\HasPurchaseForm;
use App\Livewire\Concerns\OwnerOnly;
use App\Livewire\Concerns\SavesOnce;
use App\Models\Purchase;
use App\Support\Money;
use Illuminate\Contracts\View\View;
use Livewire\Component;

class BuyPage extends Component
{
    use HasPurchaseForm, OwnerOnly, SavesOnce;

    /** @var array<string, mixed> */
    public array $form = [];

    public function mount(): void
    {
        $this->start();
    }

    private function start(): void
    {
        $this->startRequest();
        $this->form = [
            'date' => today()->toDateString(), 'supplier_id' => '', 'invoice_no' => '', 'note' => '', 'units' => [],
            'extra_cost' => '', 'extra_lines' => $this->firstLine(), 'paid_now' => '', 'paid_lines' => $this->firstLine(),
        ];
        $this->addUnit();
    }

    public function save(): void
    {
        $data = $this->withFormErrors(fn (): array => app(BuyCng::class)->validate($this->form));
        $goods = Money::sum(array_column($data['units'], 'purchase_price'));
        $this->askToConfirm($this->purchaseQuestion('cng.confirm_buy', count($data['units']), $goods, $data), 'store', [$this->requestId, $this->form]);
    }

    /**
     * @param  array<string, mixed>  $form
     */
    protected function store(string $requestId, array $form, bool $acceptBelowZero = false): void
    {
        $purchase = $this->saveOnce(fn (): Purchase => app(BuyCng::class)->handle($requestId, $form, $acceptBelowZero), 'store', [$requestId, $form, true]);

        if ($purchase !== null) {
            $this->start();
            $this->notify(__('settings.saved'));
        }
    }

    public function render(): View
    {
        return view('livewire.cng.buy-page', [...$this->purchaseOptions(), 'accounts' => $this->moneyAccounts()])->title(__('menu.cng_buy'));
    }
}
