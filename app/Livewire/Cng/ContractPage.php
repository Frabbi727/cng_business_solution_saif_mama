<?php

namespace App\Livewire\Cng;

use App\Actions\Cng\ChargeLateFee;
use App\Actions\Cng\ContractChange;
use App\Actions\Cng\RescheduleContract;
use App\Actions\Cng\ReturnCng;
use App\Actions\Cng\SettleContract;
use App\Actions\Cng\WaiveAmount;
use App\Enums\ContractStatus;
use App\Enums\KistiState;
use App\Livewire\Concerns\CollectsMoney;
use App\Models\Contract;
use App\Models\ContractEvent;
use App\Models\ContractReturn;
use App\Models\CustomerPayment;
use App\Models\Operation;
use App\Services\ContractCalculator;
use App\Services\DayCloseService;
use App\Services\KistiHistory;
use App\Support\KistiSchedule;
use App\Support\Money;
use App\Support\Typed;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Locked;
use Livewire\Component;

class ContractPage extends Component
{
    use CollectsMoney;

    /** @var array<string, class-string<ContractChange>> */
    private const CHANGES = [
        'settle' => SettleContract::class,
        'waive' => WaiveAmount::class,
        'fee' => ChargeLateFee::class,
        'dates' => RescheduleContract::class,
        'return' => ReturnCng::class,
    ];

    #[Locked]
    public int $contractId;

    /** The change the owner is filling in. */
    #[Locked]
    public string $change = '';

    /** The form that receives kisti is open. */
    #[Locked]
    public bool $isCollecting = false;

    /** The collection just saved, to offer its receipt. */
    #[Locked]
    public ?int $savedId = null;

    /** @var array<string, mixed> */
    public array $form = [];

    public function mount(Contract $contract): void
    {
        $this->contractId = $contract->id;
    }

    /**
     * Open the form that receives everything up to and including this kisti.
     */
    public function collect(int $number): void
    {
        Gate::authorize('sell');
        $contract = Contract::query()->where('status', ContractStatus::Active)->findOrFail($this->contractId);
        $rows = array_values(array_filter(app(ContractCalculator::class)->schedule($contract), fn (array $row): bool => $row['number'] <= $number && $row['state'] !== KistiState::Paid));
        $this->stop();
        $this->reset('savedId');

        // Somebody else may just have collected it.
        if ($rows !== []) {
            $this->startRequest();
            $this->isCollecting = true;
            $this->form = ['date' => today()->toDateString(), 'amounts' => [$contract->id => KistiSchedule::leftOfFirst($rows, count($rows))], 'lines' => $this->firstLine(), 'note' => ''];
        }
    }

    public function saveCollection(): void
    {
        Gate::authorize('sell');
        abort_unless($this->isCollecting, 404);
        $this->reviewCollection(Contract::query()->with('customer')->findOrFail($this->contractId)->customer);
    }

    protected function collected(Operation $operation): void
    {
        $this->stop();
        $this->savedId = $operation->id;
    }

    public function start(string $change): void
    {
        Gate::authorize('owner');
        abort_unless(isset(self::CHANGES[$change]), 404);
        $this->stop();
        $this->startRequest();
        $this->change = $change;
        $this->form = [
            'date' => today()->toDateString(), 'reason' => '', 'received' => '', 'amount' => '', 'due_date' => today()->addMonthNoOverflow()->toDateString(),
            'months' => '', 'first_due_date' => today()->addMonthNoOverflow()->toDateString(), 'agreed_value' => '', 'refund' => '', 'lines' => $this->firstLine(),
        ];
    }

    public function stop(): void
    {
        $this->cancelConfirmation();
        $this->resetErrorBag();
        $this->reset('change', 'form', 'isCollecting');
    }

    public function save(ContractCalculator $calculator): void
    {
        Gate::authorize('owner');
        abort_unless(isset(self::CHANGES[$this->change]), 404);
        $contract = Contract::query()->findOrFail($this->contractId);
        $data = $this->withFormErrors(fn (): array => app(self::CHANGES[$this->change])->validate($this->form, $contract));
        $due = Money::format($calculator->due($contract));

        $this->askToConfirm(implode(' ', array_filter([
            app(DayCloseService::class)->isClosed($data['date']) ? __('money.missed_before_count') : null,
            match ($this->change) {
                'settle' => __('cng.confirm_settle', ['received' => Money::format($data['received']), 'maf' => Money::format(app(SettleContract::class)->outcome($contract, $data['received'])['maf'])]),
                'waive' => __('cng.confirm_waive', ['amount' => Money::format($data['amount'])]),
                'fee' => __('cng.confirm_fee', ['amount' => Money::format($data['amount']), 'date' => $data['due_date']->format('d/m/Y')]),
                'dates' => __('cng.confirm_dates', ['due' => $due, 'months' => $data['months'], 'date' => $data['first_due_date']->format('d/m/Y')]),
                'return' => __('cng.confirm_return', ['value' => Money::format($data['agreed_value']), 'refund' => Money::format($data['refund']), 'due' => $due]),
            },
        ])), 'store', [$this->requestId, $this->change, $this->form]);
    }

    /**
     * @param  array<string, mixed>  $form
     */
    protected function store(string $requestId, string $change, array $form, bool $acceptBelowZero = false): void
    {
        $event = $this->saveOnce(fn (): ContractEvent => app(self::CHANGES[$change])->handle($requestId, $this->contractId, $form, $acceptBelowZero), 'store', [$requestId, $change, $form, true]);

        if ($event !== null) {
            $this->stop();
            $this->notify(__('settings.saved'));
        }
    }

    /**
     * What the owner gives up, worked out while typing.
     *
     * @param  array<string, mixed>  $position
     * @return array<string, string>|null
     */
    private function outcome(Contract $contract, array $position): ?array
    {
        $amount = fn (string $field): ?string => Money::parseOrZero(Typed::text($this->form[$field] ?? null));

        if ($this->change === 'settle' && $amount('received') !== null) {
            return app(SettleContract::class)->outcome($contract, $amount('received'));
        }

        if ($this->change === 'return' && $amount('agreed_value') !== null) {
            $loss = ContractReturn::loss($position['due'], $position['interest'], $amount('agreed_value'), $amount('refund') ?? '0.00');

            return Money::compare($loss, '0') < 0 ? ['gain' => Money::negate($loss)] : ['loss' => $loss];
        }

        return null;
    }

    public function render(ContractCalculator $calculator, KistiHistory $history): View
    {
        $isOwner = Gate::allows('owner');
        $contract = Contract::query()->with(['customer', 'unit.brand', 'unit.cngModel', 'unit.color', 'installments', 'paymentLines.moneyAccount', 'creator', 'canceller'])->findOrFail($this->contractId);
        $position = $calculator->positions(new Collection([$contract]))[$contract->id];

        $events = $contract->events()->when(! $isOwner, fn ($events) => $events->reject(fn (ContractEvent $event): bool => $event->isCancelled()))->reverse()->values();

        return view('livewire.cng.contract-page', [
            'contract' => $contract,
            'position' => $position,
            'history' => $history->of(new Collection([$contract]))[$contract->id],
            'totalValue' => Money::sum([$contract->netPrice(), $contract->interest_total, $position['charged']]),
            'received' => Money::add($contract->down_payment, $position['paid']),
            'events' => $events,
            'payments' => Collection::make($events->whereInstanceOf(CustomerPayment::class)->values())->loadMissing('paymentLines.moneyAccount'),
            'profit' => $isOwner ? Money::sub($contract->netPrice(), $contract->unit_cost) : null,
            'accounts' => $isOwner || $this->isCollecting ? $this->moneyAccounts() : [],
            'outcome' => $isOwner ? $this->outcome($contract, $position) : null,
        ])->title($contract->contract_no)->layoutData(['heading' => __('menu.cng_contracts'), 'back' => route('cng.contracts')]);
    }
}
