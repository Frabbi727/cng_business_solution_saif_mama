<?php

namespace App\Livewire\Loans;

use App\Actions\Loans\SaveLoanEntry;
use App\Enums\LoanEntryType;
use App\Livewire\Concerns\HasLoanEntryForm;
use App\Livewire\Concerns\OwnerOnly;
use App\Livewire\Concerns\ReviewsMoney;
use App\Livewire\Concerns\SavesOnce;
use App\Models\Loan;
use App\Models\LoanEntry;
use App\Models\MoneyAccount;
use App\Services\DayCloseService;
use App\Services\LoanCalculator;
use App\Support\Money;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * Pay back a loan, take more money on it, add the interest the lender charged, or note what the lender let go.
 */
class LoanEntryPage extends Component
{
    use HasLoanEntryForm, OwnerOnly, ReviewsMoney, SavesOnce;

    #[Locked]
    public Loan $loan;

    #[Locked]
    public LoanEntryType $type;

    /** @var array<string, mixed> */
    public array $form = [];

    public function mount(Loan $loan, LoanEntryType $type, LoanCalculator $calculator): void
    {
        $this->startRequest();
        $this->loan = $loan;
        $this->type = $type;
        $this->form = ['amount' => '', 'principal' => '', 'interest' => '', 'date' => today()->toDateString(), 'note' => '', 'lines' => $this->firstLine()];
        $next = $this->type === LoanEntryType::Repaid ? $calculator->details($loan)['next'] : null;

        if ($this->type === LoanEntryType::Waived) {
            $this->form['amount'] = $calculator->details($loan)['owed'];
        }

        if ($next !== null) {
            $this->form['amount'] = $next['left'];
            $this->updatedForm($next['left'], 'amount');
        }
    }

    protected function loan(): Loan
    {
        return $this->loan;
    }

    protected function entryType(): LoanEntryType
    {
        return $this->type;
    }

    public function save(LoanCalculator $calculator): void
    {
        $save = app(SaveLoanEntry::class);
        $data = $this->withFormErrors(fn (): array => $save->validate($this->type, $this->loan, $this->form));
        $isRepaid = $this->type === LoanEntryType::Repaid;
        $accounts = MoneyAccount::query()->findMany(array_column($data['lines'], 'money_account_id'))->pluck('name', 'id');
        $now = $calculator->details($this->loan)['owed'];
        $after = $isRepaid || $this->type === LoanEntryType::Waived ? Money::sub($now, $data['principal']) : Money::add($now, $data['amount']);
        $changes = array_column($data['lines'], 'amount', 'money_account_id');
        $repeats = $save->repeats($this->type, $this->loan, $data);
        $limit = $this->type === LoanEntryType::Taken ? $this->loan->approved_amount : null;
        $row = fn (string $label, string $amount, string $tone = ''): array => ['label' => $label, 'value' => Money::format($amount), 'tone' => $tone];

        $review = $this->moneyInRows(
            $this->type->label(),
            [
                'from' => $isRepaid ? $accounts->join(' + ') : $this->loan->lender,
                'to' => match ($this->type) {
                    LoanEntryType::Repaid => $this->loan->lender,
                    LoanEntryType::Taken => $accounts->join(' + '),
                    LoanEntryType::Waived => __('loans.waived'),
                    default => __('loans.owed'),
                },
                'amount' => $data['amount'],
            ],
            $data['date'],
            $data['note'],
            [
                ...(count($data['lines']) > 1 ? array_map(fn (array $line): array => $row($accounts[$line['money_account_id']], $line['amount']), $data['lines']) : []),
                ...($isRepaid ? [$row(__('loans.loan_principal'), $data['principal']), $row(__('loans.interest'), $data['interest'])] : []),
                ...($this->type === LoanEntryType::Waived ? [$row(__('loans.waived'), $data['amount'])] : []),
                $row(__('loans.owed_now'), $now),
                $row(__('loans.owed_after'), $after, 'result'),
                ...$this->accountSums($isRepaid ? array_map(Money::negate(...), $changes) : $changes),
            ],
            array_values(array_filter([
                $this->type->movesMoney() && app(DayCloseService::class)->isClosed($data['date']) ? __('money.missed_before_count') : null,
                $limit !== null && Money::compare($after, $limit) > 0 ? __('loans.over_limit', ['amount' => Money::format($limit)]) : null,
                ...$repeats->map(fn (LoanEntry $entry): string => __('loans.same_entry', ['what' => $this->type->label(), 'amount' => Money::format($entry->amount), 'by' => $entry->creator->name, 'time' => $entry->created_at->format('d/m/Y H:i')]))->all(),
            ])),
        );
        // Nothing goes from one place to another when it is waived.
        $review['route'] = $this->type === LoanEntryType::Waived ? null : $review['route'];
        $review['facts'] = [['label' => __('loans.loan_name'), 'value' => $this->loan->name], ...$review['facts']];

        $this->askToReview($review, 'store', [$this->requestId, $this->form, $repeats->modelKeys()]);
    }

    /**
     * @param  array<string, mixed>  $form
     * @param  list<int>  $seenRepeats
     */
    protected function store(string $requestId, array $form, array $seenRepeats, bool $acceptBelowZero = false): void
    {
        $entry = $this->saveOnce(
            fn (): LoanEntry => app(SaveLoanEntry::class)->handle($requestId, $this->type, $this->loan->id, $form, $acceptBelowZero, $seenRepeats),
            'store', [$requestId, $form, $seenRepeats, true],
        );

        if ($entry !== null) {
            $this->savedAndOpen('loans.taken.show', $this->loan->id);
        }
    }

    public function render(LoanCalculator $calculator): View
    {
        return view('livewire.loans.loan-entry-page', [
            'accounts' => $this->moneyAccounts(), 'details' => $calculator->details($this->loan), 'interestIsIn' => $calculator->hasInterestInOwed($this->loan), 'back' => route('loans.taken.show', $this->loan),
        ])->title(__('loans.do.'.$this->type->value))->layoutData(['back' => route('loans.taken.show', $this->loan)]);
    }
}
