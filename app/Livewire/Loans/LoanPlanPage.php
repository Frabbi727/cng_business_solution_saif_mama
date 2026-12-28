<?php

namespace App\Livewire\Loans;

use App\Actions\Loans\ChangeLoanPlan;
use App\Livewire\Concerns\OwnerOnly;
use App\Livewire\Concerns\ReviewsLoanPlan;
use App\Livewire\Concerns\SavesOnce;
use App\Models\Loan;
use App\Support\Money;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Locked;
use Livewire\Component;

class LoanPlanPage extends Component
{
    use OwnerOnly, ReviewsLoanPlan, SavesOnce;

    #[Locked]
    public Loan $loan;

    /** @var array<string, mixed> */
    public array $form = [];

    public function mount(Loan $loan): void
    {
        $this->startRequest();
        $this->loan = $loan;
        $this->form = [
            'installments' => '', 'installment_amount' => (string) $loan->plan?->installment_amount, 'every_months' => (string) ($loan->plan->every_months ?? 1),
            'first_due_date' => '', 'interest_rate' => (string) $loan->interest_rate,
        ];
    }

    public function save(ChangeLoanPlan $change): void
    {
        $plan = $this->withFormErrors(fn (): array => $change->validate($this->loan, $this->form));
        $rows = $this->planInRows($plan);

        $this->askToReview([
            'title' => __('loans.change_plan'), 'warnings' => [], 'items' => [], 'confirm' => __('money.save_now'),
            'facts' => [['label' => __('loans.loan_name'), 'value' => $this->loan->name], ...$rows['facts']],
            'sums' => [['label' => __('loans.owed_now'), 'value' => Money::format($plan['principal']), 'tone' => ''], ...$rows['sums']],
        ], 'store', [$this->requestId, $this->form]);
    }

    /**
     * @param  array<string, mixed>  $form
     */
    protected function store(string $requestId, array $form): void
    {
        $loan = $this->saveOnce(fn (): Loan => app(ChangeLoanPlan::class)->handle($requestId, $this->loan->id, $form), 'store', [$requestId, $form]);

        if ($loan !== null) {
            $this->savedAndOpen('loans.taken.show', $this->loan->id);
        }
    }

    public function render(): View
    {
        return view('livewire.loans.loan-plan-page', ['every' => $this->everyOptions(), 'back' => route('loans.taken.show', $this->loan)])
            ->title(__('loans.change_plan'))->layoutData(['back' => route('loans.taken.show', $this->loan)]);
    }
}
