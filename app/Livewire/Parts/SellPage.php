<?php

namespace App\Livewire\Parts;

use App\Actions\Parts\SellParts;
use App\Exceptions\BelowCostException;
use App\Exceptions\SamePhoneException;
use App\Livewire\Concerns\HasPartSaleForm;
use App\Livewire\Concerns\HoldsCarts;
use App\Livewire\Concerns\SavesOnce;
use App\Livewire\Concerns\ShowsProductTiles;
use App\Livewire\Concerns\TakesSalePayment;
use App\Models\HeldCart;
use App\Models\PartSale;
use App\Services\DayCloseService;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Gate;
use Livewire\Component;

class SellPage extends Component
{
    use HasPartSaleForm, HoldsCarts, SavesOnce, ShowsProductTiles, TakesSalePayment;

    /** @var array<string, mixed> */
    public array $form = [];

    public function mount(): void
    {
        $this->startRequest();
        $this->emptyCart();
    }

    public function askToEmpty(): void
    {
        $this->askToConfirm(__('parts.confirm_empty_cart'), 'emptyCart');
    }

    protected function emptyCart(): void
    {
        $this->resetErrorBag();
        $this->reset('heldCartId', 'holdName', 'cartNotice');
        $this->form = [
            'date' => today()->toDateString(), 'customer_id' => '', 'new_customer' => null, 'items' => [], 'discount_type' => '', 'discount_value' => '', 'charges' => [],
            'paid_now' => '', 'advance_used' => '', 'keep_change' => false, 'lines' => $this->firstLine(), 'note' => '',
        ];
    }

    public function save(): void
    {
        $this->ask($this->requestId, $this->form, false, false);
    }

    /**
     * One question with everything the user should know, so nothing is accepted unseen.
     *
     * @param  array<string, mixed>  $form
     */
    private function ask(string $requestId, array $form, bool $acceptBelowCost, bool $acceptSamePhone): void
    {
        $warnings = [];

        do {
            try {
                $data = $this->withFormErrors(fn (): array => app(SellParts::class)->check($this->payable($form), $acceptBelowCost, $acceptSamePhone));
            } catch (BelowCostException $exception) {
                $acceptBelowCost = true;
                $warnings[] = $exception->question();
            } catch (SamePhoneException $exception) {
                $acceptSamePhone = true;
                $warnings[] = $exception->question();
            }
        } while (! isset($data));

        if (Gate::allows('owner') && app(DayCloseService::class)->isClosed($data['date'])) {
            array_unshift($warnings, __('money.missed_before_count'));
        }

        $this->askToReview($this->reviewOf($data, $form, $warnings), 'store', [$requestId, $form, $acceptBelowCost, $acceptSamePhone]);
    }

    /**
     * @param  array<string, mixed>  $form
     */
    protected function store(string $requestId, array $form, bool $acceptBelowCost, bool $acceptSamePhone): void
    {
        try {
            $sale = $this->saveOnce(fn (): PartSale => app(SellParts::class)->handle($requestId, $this->payable($form), $acceptBelowCost, $acceptSamePhone, $this->heldCartId), 'store', [$requestId, $form, $acceptBelowCost, $acceptSamePhone]);
        } catch (BelowCostException|SamePhoneException) {
            // The cost or the customers changed since the question.
            $this->ask($requestId, $form, false, false);

            return;
        }

        if ($sale !== null) {
            $this->dispatch('sale-saved');
            $this->redirectRoute('parts.sales.show', $sale, navigate: true);
        }
    }

    public function render(): View
    {
        return view('livewire.parts.sell-page', [...$this->paymentOptions(), ...$this->tileOptions(), 'heldCarts' => HeldCart::query()->with('creator')->latest('updated_at')->get(), 'accounts' => $this->moneyAccounts()])->title(__('menu.parts_sell'));
    }
}
