<?php

namespace App\Livewire;

use App\Support\Menu;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Livewire\Component;

class Home extends Component
{
    public function render(): View
    {
        return view('livewire.home', ['menu' => Menu::for(Auth::user())])->title(__('menu.home'));
    }
}
