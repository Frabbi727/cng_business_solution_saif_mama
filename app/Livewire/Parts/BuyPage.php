<?php

namespace App\Livewire\Parts;

use App\Actions\Parts\BuyParts;
use App\Livewire\Concerns\HasPartsPurchaseForm;
use App\Livewire\Concerns\OwnerOnly;
use App\Livewire\Concerns\SavesOnce;
use App\Models\Purchase;
use App\Support\Money;
use Illuminate\Contracts\View\View;
use Livewire\Component;

class BuyPage extends Component
{
    use HasPartsPurchaseForm, OwnerOnly, SavesOnce;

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
            'date' => today()->toDateString(), 'supplier_id' => '', 'invoice_no' => '', 'note' => '', 'items' => [],
            'extra_cost' => '', 'extra_lines' => $this->firstLine(), 'paid_now' => '', 'paid_lines' => $this->firstLine(),
        ];
    }

    public function save(): void
    {
        $data = $this->withFormErrors(fn (): array => app(BuyParts::class)->validate($this->form));
        $goods = Money::sum(array_column($data['items'], 'line_total'));
        $this->askToConfirm($this->purchaseQuestion('parts.confirm_buy', ['count' => count($data['items'])], $goods, $data), 'store', [$this->requestId, $this->form]);
    }

    /**
     * @param  array<string, mixed>  $form
     */
    protected function store(string $requestId, array $form, bool $acceptBelowZero = false): void
    {
        $purchase = $this->saveOnce(fn (): Purchase => app(BuyParts::class)->handle($requestId, $form, $acceptBelowZero), 'store', [$requestId, $form, true]);

        if ($purchase !== null) {
            $this->start();
            $this->notify(__('settings.saved'));
        }
    }

    public function render(): View
    {
        return view('livewire.parts.buy-page', [...$this->partsPurchaseOptions(), 'accounts' => $this->moneyAccounts()])->title(__('menu.parts_buy'));
    }
}
