<?php

namespace App\Livewire\Cng;

use App\Actions\Cng\SellCng;
use App\Enums\InterestMode;
use App\Enums\PaymentPurpose;
use App\Enums\UnitStatus;
use App\Exceptions\BelowCostException;
use App\Exceptions\SamePhoneException;
use App\Livewire\Concerns\HasSaleForm;
use App\Livewire\Concerns\SavesOnce;
use App\Models\CngUnit;
use App\Models\Contract;
use App\Models\Customer;
use App\Models\MoneyAccount;
use App\Models\ShopSetting;
use App\Services\DayCloseService;
use App\Services\LedgerService;
use App\Services\UnitCostBreakdown;
use App\Support\KistiSchedule;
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
            'months' => '12', 'interest_by' => app(SellCng::class)->rateMode() === InterestMode::Manual ? 'taka' : 'rate', 'interest_rate' => ShopSetting::current()->interest_rate, 'interest_total' => '', 'first_due_date' => '', 'note' => '',
        ];
        $this->firstKistiNextMonth();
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

        if (Gate::allows('owner') && app(DayCloseService::class)->isClosed($data['date'])) {
            array_unshift($warnings, __('money.missed_before_count'));
        }

        $this->askToReview($this->reviewOf($data, $warnings), 'store', [$requestId, $form, $acceptBelowCost, $acceptSamePhone]);
    }

    /**
     * The whole sale in rows, from the same figures that are saved.
     *
     * @param  array<string, mixed>  $sale  from SellCng::check()
     * @param  list<string>  $warnings
     * @return array<string, mixed> for askToReview()
     */
    private function reviewOf(array $sale, array $warnings): array
    {
        $unit = CngUnit::query()->with(['brand', 'cngModel', 'color'])->findOrFail($sale['cng_unit_id']);
        $customer = $sale['new_customer'] ?? Customer::query()->findOrFail($sale['customer_id'])->only(['name', 'phone']);
        $accounts = MoneyAccount::query()->findMany(array_column($sale['lines'], 'money_account_id'))->pluck('name', 'id');
        $sum = fn (string $label, string $amount, string $tone = '', ?string $detail = null, ?string $part = null): array => ['label' => $label, 'value' => ($tone === 'less' ? '−' : '').Money::format($amount), 'tone' => $tone, 'detail' => $detail, 'part' => $part];

        $received = array_map(fn (array $line): array => $sum(__('cng.down_payment').': '.$accounts[$line['money_account_id']], $line['amount'], part: 'received'), $sale['lines']);
        $due = [];

        if ($sale['tenure_months'] > 0) {
            $total = Money::add($sale['principal'], $sale['interest_total']);
            $rows = KistiSchedule::build($total, $sale['tenure_months'], $sale['first_due_date']);
            $due = [
                $sum(__('cng.principal'), $sale['principal'], part: 'principal'),
                $sum(__('cng.interest'), $sale['interest_total'], detail: $this->interestInWords($sale), part: 'interest'),
                $sum(__('cng.due_after_sale'), $total, 'due'),
                $sum(__('cng.monthly_kisti'), $rows[0]['amount'], 'result', $this->kistiInWords($total, $rows)),
            ];
        }

        return [
            'title' => __('parts.check_sale'),
            'warnings' => $warnings,
            'facts' => array_values(array_filter([
                ['label' => __('people.customer'), 'value' => $customer['name']],
                ['label' => __('people.phone'), 'value' => $customer['phone']],
                ['label' => __('money.date'), 'value' => $sale['date']->format('d/m/Y')],
                $due === [] ? null : ['label' => __('cng.first_kisti'), 'value' => $sale['first_due_date']->format('d/m/Y')],
                $sale['note'] === null ? null : ['label' => __('money.note'), 'value' => $sale['note']],
            ])),
            'items' => [[
                'name' => $unit->name(),
                'detail' => $unit->chassis_no.' / '.$unit->engine_no,
                'discount' => Money::isZero($sale['discount_amount']) ? null : '−'.Money::format($sale['discount_amount']),
                'total' => Money::format($sale['sale_price']),
            ]],
            'bar' => $due === [] ? [] : ['received' => $sale['down_payment'], 'principal' => $sale['principal'], 'interest' => $sale['interest_total']],
            'sums' => [
                $sum(__('cng.net_price'), Money::sub($sale['sale_price'], $sale['discount_amount']), 'total'),
                ...($received === [] ? [$sum(__('cng.down_payment'), '0', part: 'received')] : $received),
                ...$due,
            ],
            'confirm' => __('parts.confirm_sale_button'),
        ];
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

    /**
     * What the chosen CNG cost, who it came from and what this sale leaves. Only for the owner.
     *
     * @param  array<string, mixed>  $terms  from SellCng::terms()
     * @return array{start: array<string, mixed>, extras: list<array<string, mixed>>, extra_total: string, before: list<array<string, mixed>>, paid: ?string, supplier_balance: ?string, profit: ?string}
     */
    private function costSheet(CngUnit $unit, array $terms): array
    {
        $unit->loadMissing(['purchase.supplier', 'purchase.paymentLines', 'purchase.units']);
        ['groups' => $groups, 'before' => $before] = app(UnitCostBreakdown::class)->of($unit);
        $start = array_shift($groups);
        $purchase = $unit->purchase;
        $canBeSold = $unit->status === UnitStatus::InStock && $terms['sale_price'] !== null && $terms['discount_amount'] !== null;

        return [
            'start' => $start,
            'extras' => array_values(array_filter($groups, fn (array $group): bool => ! Money::isZero($group['total']))),
            'extra_total' => Money::sub($unit->total_cost, $start['total']),
            'before' => $before,
            'paid' => $purchase?->paidFor(PaymentPurpose::Payment),
            'supplier_balance' => $purchase === null ? null : app(LedgerService::class)->supplierBalance($purchase->supplier),
            'profit' => $canBeSold ? Money::sub(Money::sub($terms['sale_price'], $terms['discount_amount']), $unit->total_cost) : null,
        ];
    }

    public function render(): View
    {
        $options = $this->saleOptions();
        $unit = $options['unit'];

        return view('livewire.cng.sell-page', [
            ...$options,
            'accounts' => $this->moneyAccounts(),
            'isAvailable' => $unit?->status === UnitStatus::InStock,
            'costs' => $unit !== null && Gate::allows('owner') ? $this->costSheet($unit, $options['terms']) : null,
        ])->title(__('menu.cng_sell'));
    }
}
