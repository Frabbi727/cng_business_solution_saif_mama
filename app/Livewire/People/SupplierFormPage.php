<?php

namespace App\Livewire\People;

use App\Actions\People\SaveSupplier;
use App\Livewire\Concerns\ConfirmsActions;
use App\Livewire\Concerns\MapsFormErrors;
use App\Livewire\Concerns\OwnerOnly;
use App\Models\Supplier;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * Add a supplier, or change one.
 */
class SupplierFormPage extends Component
{
    use ConfirmsActions, MapsFormErrors, OwnerOnly;

    #[Locked]
    public ?int $supplierId = null;

    /** @var array<string, ?string> */
    public array $form = ['name' => '', 'phone' => '', 'address' => ''];

    public function mount(?Supplier $supplier = null): void
    {
        if ($supplier?->exists) {
            $this->supplierId = $supplier->id;
            $this->form = $supplier->only(array_keys($this->form));
        }
    }

    public function save(): void
    {
        $data = $this->withFormErrors(fn (): array => app(SaveSupplier::class)->validate($this->form));
        $this->askToConfirm(__($this->supplierId === null ? 'people.confirm_add' : 'people.confirm_change', ['name' => $data['name']]), 'store', [$this->form]);
    }

    /**
     * @param  array<string, mixed>  $form
     */
    protected function store(array $form): void
    {
        $supplier = $this->withFormErrors(fn (): Supplier => app(SaveSupplier::class)->handle($form, $this->supplierId));
        $this->savedAndOpen('people.suppliers.show', $supplier);
    }

    public function render(): View
    {
        $back = $this->supplierId === null ? route('people.suppliers') : route('people.suppliers.show', $this->supplierId);

        return view('livewire.people.supplier-form-page', [
            'back' => $back,
        ])->title(__($this->supplierId === null ? 'people.add_supplier' : 'people.change_supplier'))->layoutData(['back' => $back]);
    }
}
