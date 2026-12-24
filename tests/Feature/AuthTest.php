<?php

use App\Enums\LogAction;
use App\Enums\UserRole;
use App\Livewire\Auth\Login;
use App\Models\ActivityLog;
use App\Models\User;
use App\Support\PhoneNumber;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Route;
use Livewire\Livewire;

function tryLogin(string $phone, string $password)
{
    return Livewire::test(Login::class)->set('phone', $phone)->set('password', $password)->call('login');
}

it('logs in with any way of typing the mobile number', function (string $typed) {
    $user = User::factory()->create(['phone' => '01712345678', 'password' => 'right-pass']);

    tryLogin($typed, 'right-pass')->assertHasNoErrors()->assertRedirect(route('home'));

    expect(Auth::id())->toBe($user->id)
        ->and(ActivityLog::sole()->action)->toBe(LogAction::Login)
        ->and(ActivityLog::sole()->user_id)->toBe($user->id);
})->with(['01712345678', '+880 1712-345678', '8801712345678', '008801712345678', '০১৭১২৩৪৫৬৭৮', '+৮৮০ ১৭১২-৩৪৫৬৭৮', '1712345678']);

it('stores mobile numbers in one form', function () {
    expect(User::factory()->create(['phone' => '+880 1712-345678'])->phone)->toBe('01712345678')
        ->and(PhoneNumber::isValid('01712345678'))->toBeTrue()
        ->and(PhoneNumber::isValid('0171234567'))->toBeFalse()
        ->and(PhoneNumber::isValid('01212345678'))->toBeFalse();
});

it('refuses a wrong password and logs the attempt without it', function () {
    User::factory()->create(['phone' => '01712345678', 'password' => 'right-pass']);

    tryLogin('01712345678', 'wrong-guess')->assertHasErrors('phone');

    $log = ActivityLog::sole();
    expect(Auth::check())->toBeFalse()
        ->and($log->action)->toBe(LogAction::LoginFailed)
        ->and($log->summary_data)->toBe(['phone' => '01712345678'])
        ->and(json_encode($log->getAttributes()))->not->toContain('wrong-guess');
});

it('refuses a switched-off user even with the right password', function () {
    User::factory()->inactive()->create(['phone' => '01712345678', 'password' => 'right-pass']);

    tryLogin('01712345678', 'right-pass')->assertHasErrors('phone');

    expect(Auth::check())->toBeFalse();
});

it('locks the number for a minute after five wrong tries', function () {
    User::factory()->create(['phone' => '01712345678', 'password' => 'right-pass']);

    foreach (range(1, 5) as $try) {
        tryLogin('01712345678', 'wrong-guess');
    }

    tryLogin('+8801712345678', 'right-pass')->assertHasErrors('phone');
    expect(Auth::check())->toBeFalse();

    $this->travel(61)->seconds();
    tryLogin('01712345678', 'right-pass')->assertHasNoErrors();
    expect(Auth::check())->toBeTrue();
});

it('logs out a switched-off user on the next request', function () {
    $user = User::factory()->create();
    $this->actingAs($user)->get(route('home'))->assertOk();

    User::whereKey($user->id)->update(['is_active' => false]);
    Auth::forgetGuards();

    $this->actingAs($user->fresh())->get(route('home'))->assertRedirect(route('login'));
    $this->assertGuest();
});

it('logs a logout', function () {
    $user = User::factory()->create();

    $this->actingAs($user)->post(route('logout'))->assertRedirect(route('login'));

    $this->assertGuest();
    expect(ActivityLog::sole())->action->toBe(LogAction::Logout)->user_id->toBe($user->id);
});

it('has no public sign-up', function () {
    $this->get('/register')->assertNotFound();
});

it('sends guests to the login page', function () {
    $this->get('/')->assertRedirect(route('home'));
    $this->get(route('home'))->assertRedirect(route('login'));
    $this->get(route('login'))->assertOk();
});

it('refuses a salesman on an owner page and logs it', function () {
    Route::middleware(['web', 'auth', 'can:owner'])->get('/owner-only', fn () => DB::transaction(fn () => 'secret'));

    $this->actingAs(User::factory()->salesman()->create())->get('/owner-only')->assertForbidden();
    expect(ActivityLog::sole())->action->toBe(LogAction::AccessRefused)->summary_data->toBe(['path' => 'owner-only']);

    $this->actingAs(User::factory()->owner()->create())->get('/owner-only')->assertOk();
});

it('creates the owner from a command that hides the password', function () {
    $this->artisan('shop:create-owner')
        ->expectsQuestion('Name', 'Saif')
        ->expectsQuestion('Mobile number', '+880 1812-345678')
        ->expectsQuestion('Password (at least 8 characters)', 'owner-pass-1')
        ->expectsQuestion('Type the password again', 'owner-pass-1')
        ->assertSuccessful();

    $owner = User::sole();
    expect($owner->role)->toBe(UserRole::SuperAdmin)
        ->and($owner->phone)->toBe('01812345678')
        ->and($owner->locale)->toBe('bn')
        ->and($owner->is_active)->toBeTrue()
        ->and(Hash::check('owner-pass-1', $owner->password))->toBeTrue()
        ->and(ActivityLog::sole()->action)->toBe(LogAction::Created);
});

it('does not create an owner with a bad number or a mismatched password', function (string $phone, string $again) {
    $this->artisan('shop:create-owner')
        ->expectsQuestion('Name', 'Saif')
        ->expectsQuestion('Mobile number', $phone)
        ->expectsQuestion('Password (at least 8 characters)', 'owner-pass-1')
        ->expectsQuestion('Type the password again', $again)
        ->assertFailed();

    expect(User::count())->toBe(0);
})->with([['12345', 'owner-pass-1'], ['01812345678', 'different-1']]);

it('refuses a role the enum does not know', function () {
    $user = User::factory()->create();

    expect(fn () => DB::table('users')->where('id', $user->id)->update(['role' => 'boss']))
        ->toThrow(QueryException::class, 'users_role_check');
});
