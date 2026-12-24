<?php

use App\Actions\Users\ResetUserPassword;
use App\Actions\Users\SaveUser;
use App\Actions\Users\SetUserActive;
use App\Enums\LogAction;
use App\Enums\UserRole;
use App\Livewire\Auth\Login;
use App\Livewire\Settings\UsersPage;
use App\Models\ActivityLog;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;

beforeEach(function () {
    $this->owner = User::factory()->owner()->create(['name' => 'Saif']);
    $this->actingAs($this->owner);
});

function addSession(User $user, string $id): void
{
    DB::table('sessions')->insert(['id' => $id, 'user_id' => $user->id, 'payload' => '', 'last_activity' => time()]);
}

it('adds a salesman who can log in', function () {
    Livewire::test(UsersPage::class)
        ->set('form.name', 'Karim')->set('form.phone', '+880 1712-345678')->set('form.role', 'salesman')->set('form.password', 'karim-pass')
        ->call('save')->assertHasNoErrors()->call('confirmed')
        ->assertSee('Karim')->assertSet('form.password', '');

    $karim = User::firstWhere('phone', '01712345678');
    expect($karim->role)->toBe(UserRole::Salesman);

    Auth::logout();
    Livewire::test(Login::class)->set('phone', '01712345678')->set('password', 'karim-pass')->call('login')->assertHasNoErrors();
    expect(Auth::id())->toBe($karim->id);
});

it('refuses a wrong or repeated mobile number and a short password', function (string $phone, string $password, string $field) {
    User::factory()->create(['phone' => '01712345678']);

    Livewire::test(UsersPage::class)->set('form.name', 'Karim')->set('form.phone', $phone)->set('form.password', $password)
        ->call('save')->assertHasErrors("form.{$field}");
})->with([['8801712345678', 'long-enough', 'phone'], ['12345', 'long-enough', 'phone'], ['01812345678', 'short', 'password']]);

it('changes a user without touching the password, and logs old and new', function () {
    $karim = User::factory()->salesman()->create(['name' => 'Karim', 'password' => 'karim-pass']);

    Livewire::test(UsersPage::class)->call('edit', $karim->id)->set('form.name', 'Karim Mia')->call('save')->assertHasNoErrors()->call('confirmed');

    expect($karim->fresh()->name)->toBe('Karim Mia')->and(Hash::check('karim-pass', $karim->fresh()->password))->toBeTrue()
        ->and(ActivityLog::sole())->old_values->toBe(['name' => 'Karim'])->new_values->toBe(['name' => 'Karim Mia']);
});

it('keeps the last active owner', function () {
    User::factory()->owner()->inactive()->create();

    expect(fn () => app(SetUserActive::class)->handle($this->owner->id, false))->toThrow(ValidationException::class)
        ->and(fn () => app(SaveUser::class)->handle(['name' => 'Saif', 'phone' => $this->owner->phone, 'role' => 'salesman'], $this->owner->id))->toThrow(ValidationException::class);

    expect($this->owner->fresh())->is_active->toBeTrue()->role->toBe(UserRole::SuperAdmin);
});

it('lets one of two owners go', function () {
    $second = User::factory()->owner()->create();

    app(SetUserActive::class)->handle($second->id, false);
    expect($second->fresh()->is_active)->toBeFalse();
});

it('locks the owners while it counts them', function () {
    $second = User::factory()->owner()->create();
    DB::enableQueryLog();

    app(SetUserActive::class)->handle($second->id, false);

    expect(collect(DB::getQueryLog())->pluck('query')->first(fn ($sql) => str_contains($sql, '"role" =') && str_contains($sql, 'for update')))->not->toBeNull();
});

it('switches a user off, ends their sessions, and back on', function () {
    $karim = User::factory()->salesman()->create();
    addSession($karim, 'karim-phone');

    Livewire::test(UsersPage::class)->call('askToToggle', $karim->id)->call('confirmed');
    expect($karim->fresh()->is_active)->toBeFalse()->and(DB::table('sessions')->count())->toBe(0);

    Livewire::test(UsersPage::class)->call('askToToggle', $karim->id)->call('confirmed');
    expect($karim->fresh()->is_active)->toBeTrue()->and(ActivityLog::count())->toBe(2);
});

it('ends the user\'s other sessions when the password is reset', function () {
    $karim = User::factory()->salesman()->create(['remember_token' => 'old-token']);
    addSession($karim, 'karim-phone');
    addSession($this->owner, 'owner-laptop');

    Livewire::test(UsersPage::class)->call('startReset', $karim->id)->set('newPassword', 'brand-new-1')->call('resetPassword')->assertHasNoErrors()
        ->call('confirmed')->assertSet('newPassword', '');

    expect(Hash::check('brand-new-1', $karim->fresh()->password))->toBeTrue()
        ->and($karim->fresh()->remember_token)->not->toBe('old-token')
        ->and(DB::table('sessions')->pluck('id')->all())->toBe(['owner-laptop']);
});

it('keeps the owner logged in here when they reset their own password', function () {
    addSession($this->owner, session()->getId());
    addSession($this->owner, 'owner-old-phone');

    app(ResetUserPassword::class)->handle($this->owner->id, 'brand-new-1');

    expect(DB::table('sessions')->pluck('id')->all())->toBe([session()->getId()]);
});

it('never writes a password to the log', function () {
    $user = app(SaveUser::class)->handle(['name' => 'Karim', 'phone' => '01712345678', 'role' => 'salesman', 'password' => 'first-secret']);
    app(ResetUserPassword::class)->handle($user->id, 'second-secret');

    $rows = DB::table('activity_logs')->get()->toJson();
    expect(ActivityLog::pluck('action')->all())->toBe([LogAction::Created, LogAction::Updated])
        ->and($rows)->not->toContain('first-secret')->not->toContain('second-secret')
        ->not->toContain(addcslashes($user->fresh()->password, '/'))->not->toContain('$2y$');
});

it('refuses a salesman', function () {
    $this->actingAs(User::factory()->salesman()->create());

    $this->get(route('settings.users'))->assertForbidden();
    Livewire::test(UsersPage::class)->assertForbidden();
    expect(fn () => app(SaveUser::class)->handle(['name' => 'X', 'phone' => '01712345678', 'role' => 'super_admin', 'password' => 'long-enough']))->toThrow(AuthorizationException::class)
        ->and(fn () => app(SetUserActive::class)->handle($this->owner->id, false))->toThrow(AuthorizationException::class)
        ->and(fn () => app(ResetUserPassword::class)->handle($this->owner->id, 'long-enough'))->toThrow(AuthorizationException::class);
});

it('forgets the question when the owner opens another user', function (string $open) {
    $first = User::factory()->create(['name' => 'Karim']);
    $second = User::factory()->create(['name' => 'Rahim']);

    Livewire::test(UsersPage::class)->call('edit', $first->id)->set('form.name', 'Changed')->call('save')
        ->call($open, $second->id)->assertSet('confirmMessage', null)
        ->call('confirmed')->assertNotDispatched('toast');

    expect($first->fresh()->name)->toBe('Karim')->and($second->fresh()->name)->toBe('Rahim');
})->with(['edit', 'startReset']);

it('saves exactly the user details the question showed', function () {
    $karim = User::factory()->create(['name' => 'Karim', 'role' => 'salesman']);

    Livewire::test(UsersPage::class)->call('edit', $karim->id)->set('form.name', 'Karim Mia')->call('save')
        ->set('form.role', 'super_admin')->call('confirmed');

    expect($karim->fresh())->name->toBe('Karim Mia')->role->toBe(UserRole::Salesman);
});
