<?php

namespace App\Livewire\Loans;

use App\Actions\Loans\AddLoan;
use App\Enums\LoanEntryType;
use App\Enums\LoanKind;
use App\Livewire\Concerns\HasPaymentLines;
use App\Livewire\Concerns\OwnerOnly;
use App\Livewire\Concerns\ReviewsLoanPlan;
use App\Livewire\Concerns\ReviewsMoney;
use App\Livewire\Concerns\SavesOnce;
use App\Models\Loan;
use App\Models\MoneyAccount;
use App\Services\DayCloseService;
use App\Support\Money;
use Illuminate\Contracts\View\View;
use Livewire\Component;

class AddLoanPage extends Component
{
    use HasPaymentLines, OwnerOnly, ReviewsLoanPlan, ReviewsMoney, SavesOnce;

    /** @var array<string, mixed> */
    public array $form = [];

    protected function lineFields(): array
    {
        return ['lines'];
    }

    public function mount(): void
    {
        $this->startRequest();
        $today = today()->toDateString();
        $this->form = [
            'name' => '', 'lender' => '', 'kind' => LoanKind::Term->value, 'already_running' => '0', 'amount' => '', 'date' => $today, 'owed_on' => $today,
            'approved_amount' => '', 'interest_rate' => '', 'reference' => '', 'end_date' => '', 'note' => '',
            'installments' => '', 'installment_amount' => '', 'every_months' => '1', 'first_due_date' => '', 'lines' => $this->firstLine(),
        ];
    }

    public function save(): void
    {
        $data = $this->withFormErrors(fn (): array => app(AddLoan::class)->validate($this->form));
        [$loan, $entry, $isRunning] = [$data['loan'], $data['entry'], $data['type'] === LoanEntryType::Owed];
        $accounts = MoneyAccount::query()->findMany(array_column($entry['lines'], 'money_account_id'))->pluck('name', 'id');
        $plan = $this->planInRows($data['plan']);
        $isOverLimit = $loan['approved_amount'] !== null && Money::compare($entry['amount'], $loan['approved_amount']) > 0;

        $review = $this->moneyInRows(
            __($isRunning ? 'loans.loan_already_running' : 'loans.add_loan'),
            ['from' => $loan['lender'], 'to' => $isRunning ? __('loans.loan_already_running') : $accounts->join(' + '), 'amount' => $entry['amount']],
            $entry['date'],
            $loan['note'],
            [
                ...(count($entry['lines']) > 1 ? array_map(fn (array $line): array => ['label' => $accounts[$line['money_account_id']], 'value' => Money::format($line['amount']), 'tone' => ''], $entry['lines']) : []),
                ...$plan['sums'],
                ['label' => __('loans.owed_after'), 'value' => Money::format($entry['amount']), 'tone' => 'result'],
                ...$this->accountSums(array_column($entry['lines'], 'amount', 'money_account_id')),
            ],
            array_values(array_filter([
                ! $isRunning && app(DayCloseService::class)->isClosed($entry['date']) ? __('money.missed_before_count') : null,
                $isOverLimit ? __('loans.over_limit', ['amount' => Money::format($loan['approved_amount'])]) : null,
                Loan::query()->listed()->whereRaw('lower(name) = ?', [mb_strtolower($loan['name'])])->exists() ? __('loans.loan_name_exists', ['name' => $loan['name']]) : null,
            ])),
        );
        $review['facts'] = [['label' => __('loans.loan_name'), 'value' => $loan['name']], ['label' => __('loans.kind'), 'value' => $loan['kind']->label()], ...$review['facts'], ...$plan['facts']];

        $this->askToReview($review, 'store', [$this->requestId, $this->form]);
    }

    /**
     * @param  array<string, mixed>  $form
     */
    protected function store(string $requestId, array $form): void
    {
        $loan = $this->saveOnce(fn (): Loan => app(AddLoan::class)->handle($requestId, $form), 'store', [$requestId, $form]);

        if ($loan !== null) {
            $this->savedAndOpen('loans.taken.show', $loan->id);
        }
    }

    public function render(): View
    {
        return view('livewire.loans.add-loan-page', ['accounts' => $this->moneyAccounts(), 'every' => $this->everyOptions()])
            ->title(__('loans.add_loan'))->layoutData(['back' => route('loans.taken')]);
    }
}
