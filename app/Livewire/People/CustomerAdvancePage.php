<?php

namespace App\Livewire\People;

use App\Actions\Customers\RecordCustomerAdvance;
use App\Enums\CustomerAdvanceType;
use App\Livewire\Concerns\HasPaymentLines;
use App\Livewire\Concerns\SavesOnce;
use App\Models\Customer;
use App\Models\CustomerAdvance;
use App\Models\MoneyAccount;
use App\Services\DayCloseService;
use App\Services\LedgerService;
use App\Support\Money;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * Takes money from a customer for later bills, or gives it back.
 */
class CustomerAdvancePage extends Component
{
    use HasPaymentLines, SavesOnce;

    #[Locked]
    public Customer $customer;

    #[Locked]
    public CustomerAdvanceType $type;

    /** @var array<string, mixed> */
    public array $form = [];

    public function mount(Customer $customer): void
    {
        $this->type = request()->query('type') === CustomerAdvanceType::Returned->value ? CustomerAdvanceType::Returned : CustomerAdvanceType::Received;
        Gate::authorize($this->type === CustomerAdvanceType::Returned ? 'owner' : 'sell');
        $this->customer = $customer;
        $this->startRequest();
        $this->form = ['amount' => '', 'date' => today()->toDateString(), 'lines' => $this->firstLine(), 'note' => ''];
    }

    protected function lineFields(): array
    {
        return ['lines'];
    }

    /**
     * @param  array<string, mixed>  $form
     * @return array<string, mixed>
     */
    private function input(array $form): array
    {
        return [...$form, 'customer_id' => (string) $this->customer->id, 'type' => $this->type->value];
    }

    public function save(): void
    {
        $data = $this->withFormErrors(fn (): array => app(RecordCustomerAdvance::class)->validate($this->input($this->form)));
        $this->askToReview($this->reviewOf($data), 'store', [$this->requestId, $this->form]);
    }

    /**
     * @param  array<string, mixed>  $form
     */
    protected function store(string $requestId, array $form, bool $acceptBelowZero = false): void
    {
        $advance = $this->saveOnce(fn (): CustomerAdvance => app(RecordCustomerAdvance::class)->handle($requestId, $this->input($form), $acceptBelowZero), 'store', [$requestId, $form, true]);

        if ($advance !== null) {
            $this->redirectRoute('people.customers.show', $this->customer, navigate: true);
        }
    }

    /**
     * @param  array<string, mixed>  $data  the clean values
     * @return array<string, mixed>
     */
    private function reviewOf(array $data): array
    {
        $accounts = MoneyAccount::query()->findMany(array_column($data['lines'], 'money_account_id'))->pluck('name', 'id');
        $isReceived = $data['type'] === CustomerAdvanceType::Received;
        $before = app(LedgerService::class)->customerAdvance($this->customer);
        $sum = fn (string $label, string $amount, string $tone = ''): array => ['label' => $label, 'value' => Money::format($amount), 'tone' => $tone];

        return [
            'title' => $data['type']->label(),
            'warnings' => Gate::allows('owner') && app(DayCloseService::class)->isClosed($data['date']) ? [__('money.missed_before_count')] : [],
            'facts' => array_values(array_filter([
                ['label' => __('money.date'), 'value' => $data['date']->format('d/m/Y')],
                ['label' => __('people.customer'), 'value' => $this->customer->name],
                $data['note'] === null ? null : ['label' => __('money.note'), 'value' => $data['note']],
            ])),
            'items' => [],
            'sums' => [
                $sum(__('money.amount'), $data['amount'], 'total'),
                ...array_map(fn (array $line): array => $sum(($isReceived ? __('money.to_which_account') : __('money.from_account')).': '.$accounts[$line['money_account_id']], $line['amount']), $data['lines']),
                $sum(__('parts.advance_before'), $before),
                $sum(__('parts.advance_after'), $isReceived ? Money::add($before, $data['amount']) : Money::sub($before, $data['amount'])),
            ],
            'confirm' => $isReceived ? __('people.confirm_receive_advance') : __('people.confirm_return_advance'),
        ];
    }

    public function render(LedgerService $ledger): View
    {
        return view('livewire.people.customer-advance-page', ['held' => $ledger->customerAdvance($this->customer), 'accounts' => $this->moneyAccounts()])
            ->title($this->type === CustomerAdvanceType::Received ? __('people.receive_advance') : __('people.return_advance'))->layoutData(['back' => route('people.customers.show', $this->customer)]);
    }
}
