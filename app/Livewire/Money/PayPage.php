<?php

namespace App\Livewire\Money;

use App\Actions\Suppliers\PaySupplier;
use App\Enums\SupplierPaymentType;
use App\Livewire\Concerns\HasSupplierPaymentForm;
use App\Livewire\Concerns\OwnerOnly;
use App\Livewire\Concerns\ReviewsMoney;
use App\Livewire\Concerns\SavesOnce;
use App\Livewire\Concerns\ShowsMoneyHistory;
use App\Models\MoneyAccount;
use App\Models\Supplier;
use App\Models\SupplierPayment;
use App\Services\DayCloseService;
use App\Services\ExpenseCalculator;
use App\Services\LedgerService;
use App\Support\Money;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Livewire\Component;

class PayPage extends Component
{
    use HasSupplierPaymentForm, OwnerOnly, ReviewsMoney, SavesOnce, ShowsMoneyHistory;

    /** @var array<string, mixed> */
    public array $form = [];

    public function mount(): void
    {
        $this->start();
        $supplier = request()->query('supplier');
        $this->form['supplier_id'] = is_string($supplier) && ctype_digit($supplier) ? $supplier : '';
    }

    private function start(): void
    {
        $this->startRequest();
        $this->form = ['type' => SupplierPaymentType::Paid->value, 'supplier_id' => '', 'amount' => '', 'date' => today()->toDateString(), 'note' => '', 'lines' => $this->firstLine()];
    }

    public function save(LedgerService $ledger): void
    {
        $data = $this->withFormErrors(fn (): array => app(PaySupplier::class)->validate($this->form));
        $supplier = Supplier::query()->findOrFail($data['supplier_id']);
        $isPaid = $data['type'] === SupplierPaymentType::Paid;
        $before = $ledger->supplierBalance($supplier);
        $after = $isPaid ? Money::sub($before, $data['amount']) : Money::add($before, $data['amount']);
        $advance = Money::negate($after);
        $accounts = MoneyAccount::query()->findMany(array_column($data['lines'], 'money_account_id'))->pluck('name', 'id');
        $names = implode(' + ', array_map(fn (array $line): string => $accounts[$line['money_account_id']], $data['lines']));

        $this->askToReview($this->moneyInRows(
            $data['type']->label(),
            ['from' => $isPaid ? $names : $supplier->name, 'to' => $isPaid ? $supplier->name : $names, 'amount' => $data['amount']],
            $data['date'],
            $data['note'],
            [
                ...(count($data['lines']) > 1 ? array_map(fn (array $line): array => ['label' => $accounts[$line['money_account_id']], 'value' => Money::format($line['amount']), 'tone' => ''], $data['lines']) : []),
                $this->supplierSum($before, false),
                $this->supplierSum($after, true),
                ...$this->accountSums(array_map(fn (string $amount): string => $isPaid ? Money::negate($amount) : $amount, array_column($data['lines'], 'amount', 'money_account_id'))),
            ],
            array_values(array_filter([
                app(DayCloseService::class)->isClosed($data['date']) ? __('money.missed_before_count') : null,
                $isPaid && Money::compare($after, '0') < 0
                    ? __('people.stays_as_advance', ['amount' => Money::format(Money::compare($advance, $data['amount']) > 0 ? $data['amount'] : $advance)]) : null,
            ])),
        ), 'store', [$this->requestId, $this->form]);
    }

    /**
     * What the shop owes the supplier, or has paid ahead. Never shown as a negative amount.
     *
     * @return array{label: string, value: string, tone: string}
     */
    private function supplierSum(string $balance, bool $isAfter): array
    {
        $isAdvance = Money::compare($balance, '0') < 0;

        return [
            'label' => __($isAdvance ? ($isAfter ? 'people.advance_after' : 'people.advance_now') : ($isAfter ? 'people.dena_after' : 'people.dena_now')),
            'value' => Money::format($isAdvance ? Money::negate($balance) : $balance),
            'tone' => $isAfter ? (Money::compare($balance, '0') > 0 ? 'due' : 'result') : '',
        ];
    }

    /**
     * Earlier payments to the chosen supplier, or to all of them.
     */
    private function paymentHistory(?Supplier $supplier): LengthAwarePaginator
    {
        return $this->historyRows(
            SupplierPayment::query()->with(['supplier', 'paymentLines.moneyAccount'])
                ->when($supplier !== null, fn (Builder $query) => $query->where('supplier_id', $supplier->id)),
            fn (Builder $query, string $words, string $like) => $query
                ->orWhereLike('note', $like)
                ->orWhereHas('supplier', fn (Builder $query) => $query->search($words))
                ->orWhereHas('paymentLines.moneyAccount', fn (Builder $account) => $account->whereLike('name', $like)),
            fn (SupplierPayment $payment): array => [
                'way' => $payment->type === SupplierPaymentType::Paid ? 'out' : 'in',
                'title' => $supplier === null ? $payment->supplier->name : $payment->type->label(),
                'detail' => ($supplier === null ? $payment->type->label().', ' : '').$this->accountsOf($payment, $payment->type->purpose()),
                'note' => $payment->note,
                'url' => $payment->correctionUrl(),
            ],
        );
    }

    /**
     * @param  array<string, mixed>  $form
     */
    protected function store(string $requestId, array $form, bool $acceptBelowZero = false): void
    {
        $payment = $this->saveOnce(fn (): SupplierPayment => app(PaySupplier::class)->handle($requestId, $form, $acceptBelowZero), 'store', [$requestId, $form, true]);

        if ($payment !== null) {
            $this->start();
            $this->notify(__('settings.saved'));
        }
    }

    public function render(ExpenseCalculator $expenses): View
    {
        $options = $this->supplierPaymentOptions();

        return view('livewire.money.pay-page', [...$options, 'payments' => $this->paymentHistory($options['supplier']), 'accounts' => $this->moneyAccounts(), 'unpaidBills' => $expenses->total()])->title(__('menu.money_pay'));
    }
}
