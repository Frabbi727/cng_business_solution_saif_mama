<?php

use App\Models\MoneyAccount;
use App\Models\User;
use App\Support\Menu;
use Illuminate\Support\Facades\Route;

/** @return array<int, string> */
function menuRoutes(User $user): array
{
    return collect(Menu::for($user))->flatMap(fn ($item) => $item['children'] === [] ? [$item['route']] : array_column($item['children'], 'route'))->all();
}

it('shows a salesman only their own pages', function () {
    expect(menuRoutes(User::factory()->salesman()->create()))->toBe(['home', 'cng.sell', 'cng.stock', 'cng.contracts', 'parts.sell', 'parts.stock', 'parts.sales', 'people.customers', 'money.receive']);
});

it('opens every page in the menu for the user who sees it', function (string $role) {
    $user = User::factory()->{$role}()->create();

    foreach (menuRoutes($user) as $route) {
        $this->actingAs($user)->get(route($route))->assertOk();
    }
})->with(['owner', 'salesman']);

it('leads from the front address to home', function () {
    $this->actingAs(User::factory()->create())->get('/')->assertRedirect('/home');
});

it('names the icon-only menu button for screen readers', function () {
    $this->actingAs(User::factory()->create())->get(route('home'))
        ->assertSee('aria-label="'.__('menu.toggle').'"', false)
        ->assertSee('aria-controls="side-menu"', false);
});

it('shows a page in the user\'s language when access is refused', function () {
    Route::middleware(['web', 'auth', 'can:owner'])->get('/owner-only', fn () => 'secret');

    $this->actingAs(User::factory()->salesman()->create())->get('/owner-only')
        ->assertForbidden()->assertSee(__('common.forbidden', locale: 'bn'));
});

it('keeps the menu open on a page below a menu item', function () {
    $this->actingAs(User::factory()->owner()->create());

    $html = $this->get(route('money.accounts.statement', MoneyAccount::sole()))->assertOk()->getContent();

    expect($html)->toMatch('/<details[^>]*\sopen\b/')
        ->toMatch('#href="'.preg_quote(route('money.accounts'), '#').'"[^>]*aria-current#');
});
