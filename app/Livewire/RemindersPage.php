<?php

namespace App\Livewire;

use App\Services\Reminders;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Livewire\Component;

class RemindersPage extends Component
{
    public function render(Reminders $reminders): View
    {
        return view('livewire.reminders-page', ['groups' => $reminders->groups(Auth::user())])->title(__('reminders.title'));
    }
}
