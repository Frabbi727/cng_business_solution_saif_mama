<?php

use App\Enums\LogAction;
use App\Enums\UserRole;
use App\Models\ActivityLog;
use App\Models\User;
use Database\Seeders\OwnerSeeder;
use Illuminate\Support\Facades\Hash;

beforeEach(fn () => config(['shop.owner' => ['name' => 'Saif', 'phone' => '+880 1712-345678', 'password' => 'seeded-pass-1']]));

it('creates the owner from the settings file, once', function () {
    $this->seed(OwnerSeeder::class);
    $this->seed(OwnerSeeder::class);

    $owner = User::sole();
    expect($owner->role)->toBe(UserRole::SuperAdmin)
        ->and($owner->phone)->toBe('01712345678')
        ->and(Hash::check('seeded-pass-1', $owner->password))->toBeTrue()
        ->and(ActivityLog::sole()->action)->toBe(LogAction::Created)
        ->and(json_encode(ActivityLog::sole()->getAttributes()))->not->toContain('seeded-pass-1');
});

it('leaves an existing owner alone', function () {
    $owner = User::factory()->owner()->create(['password' => 'my-own-pass']);

    $this->seed(OwnerSeeder::class);

    expect(User::sole()->is($owner))->toBeTrue()->and(Hash::check('my-own-pass', $owner->fresh()->password))->toBeTrue();
});

it('creates nobody when the phone or password is missing or wrong', function (array $change) {
    config(['shop.owner' => [...config('shop.owner'), ...$change]]);

    $this->seed(OwnerSeeder::class);

    expect(User::count())->toBe(0);
})->with([[['phone' => null]], [['phone' => '12345']], [['password' => null]], [['password' => 'short']]]);
