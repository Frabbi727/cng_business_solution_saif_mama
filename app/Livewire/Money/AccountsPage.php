<?php

namespace App\Livewire\Money;

use App\Actions\Money\SaveMoneyAccount;
use App\Actions\Money\SetMoneyAccountActive;
use App\Enums\MoneyAccountType;
use App\Livewire\Concerns\ConfirmsActions;
use App\Livewire\Concerns\MapsFormErrors;
use App\Livewire\Concerns\OwnerOnly;
use App\Livewire\Concerns\UsesFormDialog;
use App\Models\MoneyAccount;
use App\Support\Money;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Locked;
use Livewire\Component;

class AccountsPage extends Component
{
    use ConfirmsActions, MapsFormErrors, OwnerOnly, UsesFormDialog;

    private const EMPTY_FORM = ['name' => '', 'type' => 'bank', 'bank_name' => '', 'branch' => '', 'account_number' => ''];

    #[Locked]
    public ?int $editingId = null;

    /** @var array{name: string, type: string, bank_name: ?string, branch: ?string, account_number: ?string} */
    public array $form = self::EMPTY_FORM;

    public function edit(int $id): void
    {
        $account = MoneyAccount::query()->findOrFail($id);
        $this->closeForm();
        $this->openForm();
        $this->editingId = $id;
        $this->form = [...$account->only(['name', 'bank_name', 'branch', 'account_number']), 'type' => $account->type->value];
    }

    public function closeForm(): void
    {
        $this->cancelConfirmation();
        $this->resetErrorBag();
        $this->reset('isFormOpen', 'editingId', 'form');
    }

    public function save(): void
    {
        $data = $this->withFormErrors(fn (): array => app(SaveMoneyAccount::class)->validate($this->form));
        $this->askToConfirm(
            __($this->editingId === null ? 'money.confirm_add_account' : 'money.confirm_change_account', ['name' => $data['name']]),
            'store',
            [$this->form, $this->editingId],
        );
    }

    /**
     * @param  array<string, mixed>  $form
     */
    protected function store(array $form, ?int $id): void
    {
        $this->withFormErrors(fn (): MoneyAccount => app(SaveMoneyAccount::class)->handle($form, $id));
        $this->closeForm();
        $this->notify(__('settings.saved'));
    }

    public function askToToggle(int $id): void
    {
        $account = MoneyAccount::query()->findOrFail($id);
        $this->askToConfirm(
            __($account->is_active ? 'settings.confirm_switch_off' : 'settings.confirm_switch_on', ['name' => $account->name]),
            'setActive',
            [$id, ! $account->is_active],
        );
    }

    protected function setActive(int $id, bool $active): void
    {
        app(SetMoneyAccountActive::class)->handle($id, $active);
        $this->notify(__('settings.saved'));
    }

    public function render(): View
    {
        $accounts = MoneyAccount::query()->with('account')->orderByDesc('is_active')->orderBy('id')->get()
            ->map(fn (MoneyAccount $account): array => ['account' => $account, 'balance' => $account->balance()]);

        return view('livewire.money.accounts-page', [
            'accounts' => $accounts,
            'total' => Money::sum($accounts->pluck('balance')),
            'types' => collect(MoneyAccountType::cases())->mapWithKeys(fn (MoneyAccountType $type): array => [$type->value => $type->label()])->all(),
        ])->title(__('menu.money_accounts'));
    }
}
