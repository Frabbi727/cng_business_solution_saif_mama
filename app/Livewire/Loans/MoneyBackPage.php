<?php

namespace App\Livewire\Loans;

use App\Actions\Lending\ReceiveLending;
use App\Livewire\Concerns\HasMoneyBackForm;
use App\Livewire\Concerns\OwnerOnly;
use App\Livewire\Concerns\ReviewsMoney;
use App\Livewire\Concerns\SavesOnce;
use App\Models\Lending;
use App\Models\LendingCollection;
use App\Models\MoneyAccount;
use App\Services\DayCloseService;
use App\Services\LedgerService;
use App\Services\LendingCalculator;
use App\Support\Money;
use Illuminate\Contracts\View\View;
use Livewire\Component;

class MoneyBackPage extends Component
{
    use HasMoneyBackForm, OwnerOnly, ReviewsMoney, SavesOnce;

    /** @var array<string, mixed> */
    public array $form = [];

    public function mount(LendingCalculator $calculator, ?string $lending = null, ?string $borrower = null): void
    {
        $this->startRequest();
        $lending ??= request()->query('lending');
        $borrower ??= request()->query('borrower');

        if (is_string($borrower) && ctype_digit($borrower) && strlen($borrower) < 19) {
            $sums = $calculator->sums(Lending::query()->standing()->where('borrower_id', (int) $borrower)->pluck('id')->all());
            $open = array_keys(array_filter($sums, fn (array $sum): bool => ! Money::isZero($sum['left'])));
            $lending = count($open) === 1 ? (string) $open[0] : null;
        }

        $this->form = [
            'lending_id' => is_string($lending) && ctype_digit($lending) ? $lending : '', 'amount' => '', 'principal' => '', 'interest' => '',
            'date' => today()->toDateString(), 'note' => '', 'lines' => $this->firstLine(),
        ];
    }

    public function save(LedgerService $ledger): void
    {
        $receive = app(ReceiveLending::class);
        $data = $this->withFormErrors(fn (): array => $receive->validate($this->form));
        $lending = Lending::query()->with('borrower')->findOrFail($data['lending_id']);
        $name = $lending->borrower->name;
        $now = $ledger->borrowerBalances([$lending->borrower_id])[$lending->borrower_id];
        $accounts = MoneyAccount::query()->findMany(array_column($data['lines'], 'money_account_id'))->pluck('name', 'id');
        $repeats = $receive->repeats($data);
        $row = fn (string $label, string $amount, string $tone = ''): array => ['label' => $label, 'value' => Money::format($amount), 'tone' => $tone];

        $review = $this->moneyInRows(
            __('loans.money_back'),
            ['from' => $name, 'to' => $accounts->join(' + '), 'amount' => $data['amount']],
            $data['date'],
            $data['note'],
            [
                ...(count($data['lines']) > 1 ? array_map(fn (array $line): array => $row($accounts[$line['money_account_id']], $line['amount']), $data['lines']) : []),
                $row(__('loans.principal'), $data['principal']),
                $row(__('loans.interest'), $data['interest']),
                $row(__('loans.owes_now', ['name' => $name]), $now),
                $row(__('loans.owes_after', ['name' => $name]), Money::sub($now, $data['principal']), 'result'),
                ...$this->accountSums(array_column($data['lines'], 'amount', 'money_account_id')),
            ],
            array_values(array_filter([
                app(DayCloseService::class)->isClosed($data['date']) ? __('money.missed_before_count') : null,
                ...$repeats->map(fn (LendingCollection $back): string => __('loans.same_back', ['amount' => Money::format($back->amount), 'name' => $name, 'by' => $back->creator->name, 'time' => $back->created_at->format('d/m/Y H:i')]))->all(),
            ])),
        );
        $review['facts'][] = ['label' => __('loans.which_lending'), 'value' => collect([$lending->description, $lending->date->format('d/m/Y')])->filter()->join(', ')];

        $this->askToReview($review, 'store', [$this->requestId, $this->form, $repeats->modelKeys()]);
    }

    /**
     * @param  array<string, mixed>  $form
     * @param  list<int>  $seenRepeats
     */
    protected function store(string $requestId, array $form, array $seenRepeats): void
    {
        $back = $this->saveOnce(fn (): LendingCollection => app(ReceiveLending::class)->handle($requestId, $form, $seenRepeats), 'store', [$requestId, $form, $seenRepeats]);

        if ($back !== null) {
            $this->savedAndOpen('loans.lent.borrowers.show', $back->lending->borrower_id);
        }
    }

    public function render(): View
    {
        return view('livewire.loans.money-back-page', [...$this->moneyBackOptions(), 'accounts' => $this->moneyAccounts()])->title(__('loans.money_back'))->layoutData(['back' => route('loans.lent')]);
    }
}
