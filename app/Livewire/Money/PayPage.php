<?php

namespace App\Livewire\Money;

use App\Actions\Suppliers\PaySupplier;
use App\Enums\SupplierPaymentType;
use App\Livewire\Concerns\HasSupplierPaymentForm;
use App\Livewire\Concerns\OwnerOnly;
use App\Livewire\Concerns\SavesOnce;
use App\Models\Supplier;
use App\Models\SupplierPayment;
use App\Services\DayCloseService;
use App\Services\ExpenseCalculator;
use App\Services\LedgerService;
use App\Support\Money;
use Illuminate\Contracts\View\View;
use Livewire\Component;

class PayPage extends Component
{
    use HasSupplierPaymentForm, OwnerOnly, SavesOnce;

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
        $after = Money::sub($ledger->supplierBalance($supplier), $data['amount']);
        $words = ['name' => $supplier->name, 'amount' => Money::format($data['amount'])];

        $this->askToConfirm(implode(' ', array_filter([
            app(DayCloseService::class)->isClosed($data['date']) ? __('money.missed_before_count') : null,
            $isPaid ? __('people.confirm_pay', $words) : __('people.confirm_refund', $words),
            $isPaid && Money::compare($after, '0') < 0
                ? __('people.stays_as_advance', ['amount' => Money::format(Money::compare(Money::negate($after), $data['amount']) > 0 ? $data['amount'] : Money::negate($after))]) : null,
        ])), 'store', [$this->requestId, $this->form]);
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
        return view('livewire.money.pay-page', [...$this->supplierPaymentOptions(), 'accounts' => $this->moneyAccounts(), 'unpaidBills' => $expenses->total()])->title(__('menu.money_pay'));
    }
}
