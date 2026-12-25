<?php

namespace App\Livewire\Parts;

use App\Actions\Parts\DeletePart;
use App\Actions\Parts\SetPartActive;
use App\Livewire\Concerns\ConfirmsActions;
use App\Models\Part;
use App\Services\ProductHistory;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Livewire\WithPagination;

class PartPage extends Component
{
    use ConfirmsActions, WithPagination;

    #[Locked]
    public Part $part;

    public function askToToggle(): void
    {
        Gate::authorize('owner');
        $this->askToConfirm(
            __($this->part->is_active ? 'settings.confirm_switch_off' : 'settings.confirm_switch_on', ['name' => $this->part->fullName()]),
            'setActive', [! $this->part->is_active],
        );
    }

    protected function setActive(bool $active): void
    {
        app(SetPartActive::class)->handle($this->part->id, $active);
        $this->part->refresh();
        $this->notify(__('settings.saved'));
    }

    public function askToDelete(): void
    {
        Gate::authorize('owner');
        $this->askToConfirm(__('people.confirm_delete', ['name' => $this->part->fullName()]), 'delete');
    }

    protected function delete(): void
    {
        app(DeletePart::class)->handle($this->part->id);
        $this->redirectRoute('parts.stock', navigate: true);
    }

    public function render(ProductHistory $history): View
    {
        $this->part->loadMissing(['category.parent', 'brand', 'unit']);

        return view('livewire.parts.part-page', [
            'prices' => $history->prices($this->part)->with('user')->paginate(15, pageName: 'prices'),
            'purchases' => Gate::allows('owner') ? $history->purchases($this->part)->paginate(15, pageName: 'purchases') : null,
            'sales' => $history->sales($this->part)->paginate(15, pageName: 'sales'),
        ])->title($this->part->fullName())->layoutData(['heading' => __('menu.parts_stock'), 'back' => route('parts.stock')]);
    }
}
