<?php

namespace App\Livewire\Parts;

use App\Actions\Parts\ReturnToSupplier;
use App\Livewire\Concerns\HasSupplierReturnForm;
use App\Livewire\Concerns\OwnerOnly;
use App\Livewire\Concerns\SavesOnce;
use App\Models\MoneyAccount;
use App\Models\Part;
use App\Models\Supplier;
use App\Models\SupplierReturn;
use App\Services\DayCloseService;
use App\Services\LedgerService;
use App\Support\Money;
use App\Support\Quantity;
use Illuminate\Contracts\View\View;
use Livewire\Component;

class NewSupplierReturnPage extends Component
{
    use HasSupplierReturnForm, OwnerOnly, SavesOnce;

    /** @var array<string, mixed> */
    public array $form = [];

    public function mount(): void
    {
        $supplier = request()->query('supplier');
        $this->startRequest();
        $this->form = [
            'date' => today()->toDateString(), 'supplier_id' => is_string($supplier) && ctype_digit($supplier) ? $supplier : '',
            'items' => [], 'refund' => '', 'lines' => $this->firstLine(), 'note' => '',
        ];
    }

    public function save(): void
    {
        $data = $this->withFormErrors(fn (): array => app(ReturnToSupplier::class)->validate($this->form));
        $this->askToReview($this->reviewOf($data), 'store', [$this->requestId, $this->form]);
    }

    /**
     * @param  array<string, mixed>  $form
     */
    protected function store(string $requestId, array $form, bool $acceptBelowZero = false): void
    {
        $return = $this->saveOnce(fn (): SupplierReturn => app(ReturnToSupplier::class)->handle($requestId, $form, $acceptBelowZero), 'store', [$requestId, $form, true]);

        if ($return !== null) {
            $this->redirectRoute('parts.supplier-returns', navigate: true);
        }
    }

    /**
     * Everything about the return, from the same figures that are saved.
     *
     * @param  array<string, mixed>  $data  the clean values
     * @return array<string, mixed>
     */
    private function reviewOf(array $data): array
    {
        $supplier = Supplier::query()->findOrFail($data['supplier_id']);
        $parts = Part::query()->with(['brand', 'unit'])->findMany(array_column($data['items'], 'part_id'))->keyBy('id');
        $accounts = MoneyAccount::query()->findMany(array_column($data['lines'], 'money_account_id'))->pluck('name', 'id');
        $before = app(LedgerService::class)->supplierBalance($supplier);
        $sum = fn (string $label, string $amount, string $tone = ''): array => ['label' => $label, 'value' => Money::format($amount), 'tone' => $tone];
        $balance = fn (string $dena, string $owe, string $advance): array => $sum(Money::compare($dena, '0') < 0 ? $advance : $owe, ltrim($dena, '-'));

        return [
            'title' => __('parts.check_supplier_return'),
            'warnings' => app(DayCloseService::class)->isClosed($data['date']) ? [__('money.missed_before_count')] : [],
            'facts' => array_values(array_filter([
                ['label' => __('money.date'), 'value' => $data['date']->format('d/m/Y')],
                ['label' => __('people.supplier'), 'value' => $supplier->name],
                $data['note'] === null ? null : ['label' => __('money.note'), 'value' => $data['note']],
            ])),
            'items' => array_map(fn (array $item): array => [
                'name' => $parts[$item['part_id']]->fullName(), 'detail' => Quantity::format($item['qty']).' '.$parts[$item['part_id']]->unit->name,
                'discount' => null, 'total' => Money::format($item['value']),
            ], $data['items']),
            'sums' => [
                $sum(__('parts.total'), $data['value'], 'total'),
                ...array_map(fn (array $line): array => $sum(__('parts.received').': '.$accounts[$line['money_account_id']], $line['amount']), $data['lines']),
                $balance($before, __('parts.owe_before'), __('parts.advance_before')),
                $balance(Money::add(Money::sub($before, $data['value']), $data['refund']), __('parts.owe_after'), __('parts.advance_after')),
            ],
            'confirm' => __('parts.confirm_supplier_return'),
        ];
    }

    public function render(): View
    {
        return view('livewire.parts.new-supplier-return-page', [...$this->supplierReturnOptions(), 'accounts' => $this->moneyAccounts()])->title(__('parts.new_supplier_return'))->layoutData(['back' => route('parts.supplier-returns')]);
    }
}
