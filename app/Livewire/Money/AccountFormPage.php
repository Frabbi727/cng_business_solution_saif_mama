<?php

namespace App\Livewire\Money;

use App\Actions\Money\SaveMoneyAccount;
use App\Enums\MoneyAccountType;
use App\Livewire\Concerns\ConfirmsActions;
use App\Livewire\Concerns\MapsFormErrors;
use App\Livewire\Concerns\OwnerOnly;
use App\Models\MoneyAccount;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * Add a cash box, bank or mobile account, or change one. The kind is chosen once.
 */
class AccountFormPage extends Component
{
    use ConfirmsActions, MapsFormErrors, OwnerOnly;

    #[Locked]
    public ?int $accountId = null;

    /** @var array{name: string, type: string, bank_name: ?string, branch: ?string, account_number: ?string} */
    public array $form = ['name' => '', 'type' => 'bank', 'bank_name' => '', 'branch' => '', 'account_number' => ''];

    public function mount(?MoneyAccount $moneyAccount = null): void
    {
        if ($moneyAccount?->exists) {
            $this->accountId = $moneyAccount->id;
            $this->form = [...$moneyAccount->only(['name', 'bank_name', 'branch', 'account_number']), 'type' => $moneyAccount->type->value];
        }
    }

    public function save(): void
    {
        $data = $this->withFormErrors(fn (): array => app(SaveMoneyAccount::class)->validate($this->form));
        $this->askToConfirm(__($this->accountId === null ? 'money.confirm_add_account' : 'money.confirm_change_account', ['name' => $data['name']]), 'store', [$this->form]);
    }

    /**
     * @param  array<string, mixed>  $form
     */
    protected function store(array $form): void
    {
        $this->withFormErrors(fn (): MoneyAccount => app(SaveMoneyAccount::class)->handle($form, $this->accountId));
        $this->savedAndOpen('money.accounts');
    }

    public function render(): View
    {
        return view('livewire.money.account-form-page', [
            'types' => collect(MoneyAccountType::cases())->mapWithKeys(fn (MoneyAccountType $type): array => [$type->value => $type->label()])->all(),
        ])->title(__($this->accountId === null ? 'money.add_account' : 'money.change_account'))->layoutData(['back' => route('money.accounts')]);
    }
}
