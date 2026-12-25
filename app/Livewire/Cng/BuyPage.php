<?php

namespace App\Livewire\Cng;

use App\Actions\Cng\BuyCng;
use App\Livewire\Concerns\HasPurchaseForm;
use App\Livewire\Concerns\OwnerOnly;
use App\Livewire\Concerns\SavesOnce;
use App\Models\CngUnit;
use App\Models\Purchase;
use App\Support\Money;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Arr;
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

    /**
     * @param  array<string, mixed>  $kept  what stays from the form before
     * @param  array<string, mixed>  $keptUnit
     */
    private function start(array $kept = [], array $keptUnit = []): void
    {
        $this->startRequest();
        $this->form = [
            'date' => today()->toDateString(), 'supplier_id' => '', 'invoice_no' => '', 'note' => '',
            'units' => [['id' => '', 'brand_id' => '', 'model_id' => '', 'color_id' => '', 'chassis_no' => '', 'engine_no' => '', 'price' => '', 'carrying' => '', 'decoration' => '', ...$keptUnit]],
            'extra_lines' => $this->firstLine(), 'paid_now' => '', 'paid_lines' => $this->firstLine(),
            ...$kept,
        ];
    }

    public function save(bool $addsAnother = false): void
    {
        $data = $this->withFormErrors(fn (): array => app(BuyCng::class)->validate($this->form));
        $unit = new CngUnit(Arr::except($data['units'][0], 'id'));
        $about = ['cng' => $unit->name().', '.$unit->chassis_no, 'cost' => Money::format($unit->boughtFor())];
        $this->askToConfirm($this->purchaseQuestion('cng.confirm_buy', $about, $unit->purchase_price, $data), 'store', [$this->requestId, $this->form, $addsAnother]);
    }

    public function saveAndAddAnother(): void
    {
        $this->save(true);
    }

    /**
     * @param  array<string, mixed>  $form
     */
    protected function store(string $requestId, array $form, bool $addsAnother, bool $acceptBelowZero = false): void
    {
        $purchase = $this->saveOnce(fn (): Purchase => app(BuyCng::class)->handle($requestId, $form, $acceptBelowZero), 'store', [$requestId, $form, $addsAnother, true]);

        if ($purchase === null) {
            return;
        }

        if (! $addsAnother) {
            $this->savedAndOpen('cng.stock.show', $purchase->units()->firstOrFail());

            return;
        }

        // CNGs of one delivery are entered one after another, so what they share stays.
        $this->start(Arr::only($form, ['date', 'supplier_id', 'invoice_no']), Arr::only(Arr::first($form['units'], fn (mixed $unit): bool => is_array($unit)), ['brand_id', 'model_id']));
        $this->notify(__('settings.saved'));
    }

    public function render(): View
    {
        return view('livewire.cng.buy-page', [...$this->purchaseOptions(), 'accounts' => $this->moneyAccounts()])->title(__('menu.cng_buy'));
    }
}
