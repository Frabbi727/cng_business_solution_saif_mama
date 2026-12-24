<?php

namespace App\Livewire\Cng;

use App\Actions\Cng\SellCng;
use App\Exceptions\BelowCostException;
use App\Exceptions\SamePhoneException;
use App\Livewire\Concerns\HasSaleForm;
use App\Livewire\Concerns\SavesOnce;
use App\Models\CngUnit;
use App\Models\Contract;
use App\Models\Customer;
use App\Models\ShopSetting;
use App\Services\DayCloseService;
use App\Support\Money;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Gate;
use Livewire\Component;

class SellPage extends Component
{
    use HasSaleForm, SavesOnce;

    /** @var array<string, mixed> */
    public array $form = [];

    public function mount(): void
    {
        $this->startRequest();
        $unit = request()->query('unit');
        $this->form = [
            'date' => today()->toDateString(), 'cng_unit_id' => is_string($unit) && ctype_digit($unit) ? $unit : '', 'customer_id' => '', 'new_customer' => null,
            'sale_price' => '', 'discount_type' => '', 'discount_value' => '', 'down_payment' => '', 'lines' => $this->firstLine(),
            'months' => '12', 'interest_rate' => ShopSetting::current()->interest_rate, 'interest_total' => '', 'first_due_date' => '', 'note' => '',
        ];
        $this->firstKistiNextMonth();
    }

    public function startCustomer(): void
    {
        $this->form['customer_id'] = '';
        $this->form['new_customer'] = ['name' => '', 'phone' => '', 'nid' => '', 'address' => '', 'guarantor_name' => '', 'guarantor_phone' => ''];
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
                $data = $this->withFormErrors(fn (): array => app(SellCng::class)->check($form, $acceptBelowCost, $acceptSamePhone));
            } catch (BelowCostException $exception) {
                $acceptBelowCost = true;
                $warnings[] = $exception->question();
            } catch (SamePhoneException $exception) {
                $acceptSamePhone = true;
                $warnings[] = $exception->question();
            }
        } while (! isset($data));

        $unit = CngUnit::query()->with(['brand', 'cngModel', 'color'])->findOrFail($data['cng_unit_id']);
        $words = [
            'cng' => $unit->name().', '.$unit->chassis_no,
            'customer' => $data['new_customer']['name'] ?? Customer::query()->whereKey($data['customer_id'])->value('name'),
            'price' => Money::format(Money::sub($data['sale_price'], $data['discount_amount'])),
            'down' => Money::format($data['down_payment']),
            'baki' => Money::format(Money::add($data['principal'], $data['interest_total'])),
            'interest' => Money::format($data['interest_total']),
            'months' => $data['tenure_months'],
        ];

        if (Gate::allows('owner') && app(DayCloseService::class)->isClosed($data['date'])) {
            array_unshift($warnings, __('money.missed_before_count'));
        }

        $this->askToConfirm(
            implode(' ', [...$warnings, $data['tenure_months'] === 0 ? __('cng.confirm_cash_sale', $words) : __('cng.confirm_kisti_sale', $words)]),
            'store',
            [$requestId, $form, $acceptBelowCost, $acceptSamePhone],
        );
    }

    /**
     * @param  array<string, mixed>  $form
     */
    protected function store(string $requestId, array $form, bool $acceptBelowCost, bool $acceptSamePhone): void
    {
        try {
            $contract = $this->saveOnce(fn (): Contract => app(SellCng::class)->handle($requestId, $form, $acceptBelowCost, $acceptSamePhone), 'store', [$requestId, $form, $acceptBelowCost, $acceptSamePhone]);
        } catch (BelowCostException|SamePhoneException) {
            // The cost or the customers changed since the question.
            $this->ask($requestId, $form, false, false);

            return;
        }

        if ($contract !== null) {
            $this->redirectRoute('cng.contracts.show', $contract, navigate: true);
        }
    }

    public function render(): View
    {
        return view('livewire.cng.sell-page', [...$this->saleOptions(), 'accounts' => $this->moneyAccounts()])->title(__('menu.cng_sell'));
    }
}
