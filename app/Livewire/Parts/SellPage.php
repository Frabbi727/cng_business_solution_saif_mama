<?php

namespace App\Livewire\Parts;

use App\Actions\Parts\SellParts;
use App\Exceptions\BelowCostException;
use App\Exceptions\SamePhoneException;
use App\Livewire\Concerns\HasPartSaleForm;
use App\Livewire\Concerns\SavesOnce;
use App\Models\Customer;
use App\Models\PartSale;
use App\Services\DayCloseService;
use App\Support\Money;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Gate;
use Livewire\Component;

class SellPage extends Component
{
    use HasPartSaleForm, SavesOnce;

    /** @var array<string, mixed> */
    public array $form = [];

    public function mount(): void
    {
        $this->startRequest();
        $this->form = [
            'date' => today()->toDateString(), 'customer_id' => '', 'new_customer' => null, 'items' => [], 'discount_type' => '', 'discount_value' => '',
            'paid_now' => '', 'lines' => $this->firstLine(), 'note' => '',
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
                $data = $this->withFormErrors(fn (): array => app(SellParts::class)->check($form, $acceptBelowCost, $acceptSamePhone));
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

        $baki = Money::sub($data['total'], $data['paid_now']);
        $words = [
            'count' => count($data['items']),
            'customer' => $data['new_customer']['name'] ?? Customer::query()->whereKey($data['customer_id'])->value('name') ?? __('parts.walk_in'),
            'total' => Money::format($data['total']), 'paid' => Money::format($data['paid_now']), 'baki' => Money::format($baki),
        ];
        $this->askToConfirm(
            implode(' ', [...$warnings, Money::isZero($baki) ? __('parts.confirm_sale', $words) : __('parts.confirm_baki_sale', $words)]),
            'store', [$requestId, $form, $acceptBelowCost, $acceptSamePhone],
        );
    }

    /**
     * @param  array<string, mixed>  $form
     */
    protected function store(string $requestId, array $form, bool $acceptBelowCost, bool $acceptSamePhone): void
    {
        try {
            $sale = $this->saveOnce(fn (): PartSale => app(SellParts::class)->handle($requestId, $form, $acceptBelowCost, $acceptSamePhone), 'store', [$requestId, $form, $acceptBelowCost, $acceptSamePhone]);
        } catch (BelowCostException|SamePhoneException) {
            // The cost or the customers changed since the question.
            $this->ask($requestId, $form, false, false);

            return;
        }

        if ($sale !== null) {
            $this->redirectRoute('parts.sales.show', $sale, navigate: true);
        }
    }

    public function render(): View
    {
        return view('livewire.parts.sell-page', [...$this->partSaleOptions(), 'accounts' => $this->moneyAccounts()])->title(__('menu.parts_sell'));
    }
}
