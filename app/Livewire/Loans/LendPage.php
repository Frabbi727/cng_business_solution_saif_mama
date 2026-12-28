<?php

namespace App\Livewire\Loans;

use App\Actions\Lending\LendMoney;
use App\Enums\LendingInterest;
use App\Livewire\Concerns\HasLendingForm;
use App\Livewire\Concerns\OwnerOnly;
use App\Livewire\Concerns\ReviewsMoney;
use App\Livewire\Concerns\SavesOnce;
use App\Models\Borrower;
use App\Models\Lending;
use App\Models\MoneyAccount;
use App\Services\DayCloseService;
use App\Services\LedgerService;
use App\Support\Money;
use Illuminate\Contracts\View\View;
use Livewire\Component;

class LendPage extends Component
{
    use HasLendingForm, OwnerOnly, ReviewsMoney, SavesOnce;

    /** @var array<string, mixed> */
    public array $form = [];

    public string $borrowerSearch = '';

    public function mount(?string $borrower = null): void
    {
        $this->startRequest();
        $borrower ??= request()->query('borrower');
        $this->form = [
            'borrower_id' => is_string($borrower) && ctype_digit($borrower) ? $borrower : '', 'new_borrower' => null, 'description' => '', 'amount' => '', 'already_running' => '0',
            'date' => today()->toDateString(), 'return_date' => '', 'interest_type' => LendingInterest::None->value, 'interest_value' => '', 'note' => '', 'lines' => $this->firstLine(),
        ];
    }

    public function chooseBorrower(int $id): void
    {
        $this->form = [...$this->form, 'borrower_id' => (string) $id, 'new_borrower' => null];
        $this->borrowerSearch = '';
        $this->resetErrorBag('form.borrower_id');
    }

    public function changeBorrower(): void
    {
        $this->form = [...$this->form, 'borrower_id' => '', 'new_borrower' => null];
    }

    /**
     * What was typed in the search is usually the name.
     */
    public function startBorrower(): void
    {
        $typed = trim($this->borrowerSearch);
        $isNumber = preg_match('/\p{L}/u', $typed) !== 1;
        $this->form = [...$this->form, 'borrower_id' => '', 'new_borrower' => ['name' => $isNumber ? '' : $typed, 'phone' => $isNumber ? $typed : '', 'note' => '']];
        $this->borrowerSearch = '';
        $this->resetErrorBag('form.borrower_id');
    }

    public function save(LedgerService $ledger): void
    {
        $lend = app(LendMoney::class);
        $data = $this->withFormErrors(fn (): array => $lend->validate($this->form));
        $borrower = $data['borrower_id'] === null ? null : Borrower::query()->findOrFail($data['borrower_id']);
        $name = $borrower === null ? $data['new_borrower']['name'] : $borrower->name;
        $accounts = MoneyAccount::query()->findMany(array_column($data['lines'], 'money_account_id'))->pluck('name', 'id');
        $now = $borrower === null ? '0.00' : $ledger->borrowerBalances([$borrower->id])[$borrower->id];
        $repeats = $lend->repeats($data);
        $same = $borrower === null ? $this->sameBorrower($data['new_borrower']) : null;

        $review = $this->moneyInRows(
            __($data['already_running'] ? 'loans.already_running' : 'loans.lend'),
            ['from' => $data['already_running'] ? __('loans.already_running') : $accounts->join(' + '), 'to' => $name, 'amount' => $data['amount']],
            $data['date'],
            $data['note'],
            [
                ...(count($data['lines']) > 1 ? array_map(fn (array $line): array => ['label' => $accounts[$line['money_account_id']], 'value' => Money::format($line['amount']), 'tone' => ''], $data['lines']) : []),
                ...(Money::isZero($data['interest']) ? [] : [['label' => __('loans.interest_agreed'), 'value' => Money::format($data['interest']), 'tone' => '']]),
                ['label' => __('loans.owes_now', ['name' => $name]), 'value' => Money::format($now), 'tone' => ''],
                ['label' => __('loans.owes_after', ['name' => $name]), 'value' => Money::format(Money::add($now, $data['amount'])), 'tone' => 'result'],
                ...$this->accountSums(array_map(Money::negate(...), array_column($data['lines'], 'amount', 'money_account_id'))),
            ],
            array_values(array_filter([
                ! $data['already_running'] && app(DayCloseService::class)->isClosed($data['date']) ? __('money.missed_before_count') : null,
                $same === null ? null : __('loans.name_exists', ['name' => $same->name]),
                ...$repeats->map(fn (Lending $lending): string => __('loans.same_lent', ['amount' => Money::format($lending->amount), 'name' => $name, 'by' => $lending->creator->name, 'time' => $lending->created_at->format('d/m/Y H:i')]))->all(),
            ])),
        );
        $extra = [
            $data['description'] === null ? null : ['label' => __('validation.attributes.description'), 'value' => $data['description']],
            $data['return_date'] === null ? null : ['label' => __('loans.due_back'), 'value' => $data['return_date']->format('d/m/Y')],
        ];
        $review['facts'] = [...$review['facts'], ...array_values(array_filter($extra))];

        $this->askToReview($review, 'store', [$this->requestId, $this->form, $repeats->modelKeys()]);
    }

    /**
     * Somebody already on the list with this name or phone.
     *
     * @param  array{name: string, phone: ?string}  $new
     */
    private function sameBorrower(array $new): ?Borrower
    {
        return Borrower::query()->whereRaw('lower(name) = ?', [mb_strtolower($new['name'])])
            ->when($new['phone'] !== null, fn ($query) => $query->orWhere('phone', $new['phone']))->first();
    }

    /**
     * @param  array<string, mixed>  $form
     * @param  list<int>  $seenRepeats
     */
    protected function store(string $requestId, array $form, array $seenRepeats, bool $acceptBelowZero = false): void
    {
        $lending = $this->saveOnce(fn (): Lending => app(LendMoney::class)->handle($requestId, $form, $acceptBelowZero, $seenRepeats), 'store', [$requestId, $form, $seenRepeats, true]);

        if ($lending !== null) {
            $this->savedAndOpen('loans.lent.borrowers.show', $lending->borrower_id);
        }
    }

    public function render(): View
    {
        return view('livewire.loans.lend-page', [
            ...$this->lendingOptions(),
            'accounts' => $this->moneyAccounts(),
            'found' => trim($this->borrowerSearch) === '' ? collect() : Borrower::query()->search($this->borrowerSearch)->orderBy('name')->limit(8)->get(),
        ])->title(__('loans.lend'))->layoutData(['back' => route('loans.lent')]);
    }
}
