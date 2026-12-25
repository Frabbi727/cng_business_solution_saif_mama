<?php

namespace App\Livewire\People;

use App\Actions\People\SaveSupplier;
use App\Livewire\Concerns\ConfirmsActions;
use App\Livewire\Concerns\MapsFormErrors;
use App\Livewire\Concerns\OwnerOnly;
use App\Livewire\Concerns\UsesFormDialog;
use App\Models\Supplier;
use App\Services\LedgerService;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

class SuppliersPage extends Component
{
    use ConfirmsActions, MapsFormErrors, OwnerOnly, UsesFormDialog, WithPagination;

    #[Url]
    public string $search = '';

    /** @var array<string, ?string> */
    public array $form = ['name' => '', 'phone' => '', 'address' => ''];

    public function updatedSearch(): void
    {
        $this->resetPage();
    }

    public function save(): void
    {
        $data = $this->withFormErrors(fn (): array => app(SaveSupplier::class)->validate($this->form));
        $this->askToConfirm(__('people.confirm_add', ['name' => $data['name']]), 'store', [$this->form]);
    }

    /**
     * @param  array<string, mixed>  $form
     */
    protected function store(array $form): void
    {
        $this->withFormErrors(fn (): Supplier => app(SaveSupplier::class)->handle($form));
        $this->closeForm();
        $this->notify(__('settings.saved'));
    }

    public function render(LedgerService $ledger): View
    {
        $suppliers = Supplier::query()->search($this->search)->orderByDesc('is_active')->orderBy('name')->orderBy('id')->paginate(25);

        return view('livewire.people.suppliers-page', [
            'suppliers' => $suppliers,
            'balances' => $ledger->supplierBalances($suppliers->modelKeys()),
        ])->title(__('menu.people_suppliers'));
    }
}
