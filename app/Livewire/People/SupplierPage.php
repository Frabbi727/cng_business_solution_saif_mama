<?php

namespace App\Livewire\People;

use App\Actions\People\SaveSupplier;
use App\Livewire\Concerns\EditsPerson;
use App\Livewire\Concerns\OwnerOnly;
use App\Models\Supplier;
use App\Services\LedgerService;
use App\Services\ReportService;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Livewire\WithPagination;

class SupplierPage extends Component
{
    use EditsPerson, OwnerOnly, WithPagination;

    #[Locked]
    public Supplier $supplier;

    public function save(): void
    {
        $data = $this->withFormErrors(fn (): array => app(SaveSupplier::class)->validate($this->form));
        $this->askToConfirm(__('people.confirm_change', ['name' => $data['name']]), 'store', [$this->form]);
    }

    /**
     * @param  array<string, mixed>  $form
     */
    protected function store(array $form): void
    {
        $this->supplier = $this->withFormErrors(fn (): Supplier => app(SaveSupplier::class)->handle($form, $this->supplier->id));
        $this->stop();
        $this->notify(__('settings.saved'));
    }

    protected function person(): Supplier
    {
        return $this->supplier;
    }

    protected function listRoute(): string
    {
        return 'people.suppliers';
    }

    protected function fields(): array
    {
        return ['name', 'phone', 'address'];
    }

    public function render(LedgerService $ledger, ReportService $reports): View
    {
        return view('livewire.people.supplier-page', [
            'balance' => $ledger->supplierBalance($this->supplier),
            'history' => $reports->partyHistory($this->supplier),
        ])->title($this->supplier->name);
    }
}
