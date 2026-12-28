<?php

namespace App\Livewire\Loans;

use App\Actions\Lending\ReceiveLending;
use App\Livewire\Concerns\OwnerOnly;
use App\Livewire\Concerns\ReviewsMoney;
use App\Livewire\Concerns\SavesOnce;
use App\Models\Lending;
use App\Models\LendingCollection;
use App\Services\LedgerService;
use App\Services\LendingCalculator;
use App\Support\Money;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * Let go of lent money that will not come back.
 */
class LendingWaivePage extends Component
{
    use OwnerOnly, ReviewsMoney, SavesOnce;

    #[Locked]
    public Lending $lending;

    /** @var array<string, mixed> */
    public array $form = [];

    public function mount(Lending $lending, LendingCalculator $calculator): void
    {
        $this->startRequest();
        $this->lending = $lending;
        $this->form = ['amount' => $calculator->sums([$lending->id])[$lending->id]['left'], 'date' => today()->toDateString(), 'note' => ''];
    }

    public function save(LedgerService $ledger): void
    {
        $receive = app(ReceiveLending::class);
        $form = [...$this->form, 'lending_id' => (string) $this->lending->id];
        $data = $this->withFormErrors(fn (): array => $receive->validate($form, isWaived: true));
        $name = $this->lending->borrower->name;
        $now = $ledger->borrowerBalances([$this->lending->borrower_id])[$this->lending->borrower_id];
        $repeats = $receive->repeats($data);

        $review = $this->moneyInRows(
            __('loans.lending_waived'),
            ['from' => $name, 'to' => __('loans.waived'), 'amount' => $data['amount']],
            $data['date'],
            $data['note'],
            [
                ['label' => __('loans.waived'), 'value' => Money::format($data['amount']), 'tone' => ''],
                ['label' => __('loans.owes_now', ['name' => $name]), 'value' => Money::format($now), 'tone' => ''],
                ['label' => __('loans.owes_after', ['name' => $name]), 'value' => Money::format(Money::sub($now, $data['amount'])), 'tone' => 'result'],
            ],
            $repeats->map(fn (LendingCollection $let): string => __('loans.same_entry', ['what' => __('loans.lending_waived'), 'amount' => Money::format($let->amount), 'by' => $let->creator->name, 'time' => $let->created_at->format('d/m/Y H:i')]))->values()->all(),
        );
        // No money goes from one place to another.
        $review['route'] = null;
        $review['facts'][] = ['label' => __('loans.lendings'), 'value' => collect([$this->lending->description, $this->lending->date->format('d/m/Y')])->filter()->join(', ')];

        $this->askToReview($review, 'store', [$this->requestId, $form, $repeats->modelKeys()]);
    }

    /**
     * @param  array<string, mixed>  $form
     * @param  list<int>  $seenRepeats
     */
    protected function store(string $requestId, array $form, array $seenRepeats): void
    {
        $let = $this->saveOnce(fn (): LendingCollection => app(ReceiveLending::class)->handle($requestId, $form, $seenRepeats, true), 'store', [$requestId, $form, $seenRepeats]);

        if ($let !== null) {
            $this->savedAndOpen('loans.lent.borrowers.show', $this->lending->borrower_id);
        }
    }

    public function render(LendingCalculator $calculator): View
    {
        $back = route('loans.lent.borrowers.show', $this->lending->borrower_id);

        return view('livewire.loans.lending-waive-page', ['sum' => $calculator->sums([$this->lending->id])[$this->lending->id], 'back' => $back])
            ->title(__('loans.lending_waived'))->layoutData(['back' => $back]);
    }
}
