<?php

namespace App\Livewire\Cng;

use App\Actions\Cng\BuyCng;
use App\Livewire\Concerns\HasPurchaseForm;
use App\Livewire\Concerns\OwnerOnly;
use App\Livewire\Concerns\SavesOnce;
use App\Models\Purchase;
use App\Models\Supplier;
use App\Services\DayCloseService;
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
        $dena = Money::sub($goods, $data['paid_now']);

        $this->askToConfirm(implode(' ', array_filter([
            app(DayCloseService::class)->isClosed($data['date']) ? __('money.missed_before_count') : null,
            __('cng.confirm_buy', [
                'count' => count($data['units']),
                'amount' => Money::format($goods),
                'supplier' => Supplier::query()->whereKey($data['supplier_id'])->value('name'),
                'paid' => Money::format($data['paid_now']),
            ]),
            match (Money::compare($dena, '0')) {
                1 => __('cng.leaves_dena', ['amount' => Money::format($dena)]),
                -1 => __('cng.leaves_advance', ['amount' => Money::format(Money::negate($dena))]),
                default => null,
            },
        ])), 'store', [$this->requestId, $this->form]);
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
