<?php

use App\Enums\LogAction;
use App\Models\ActivityLog;
use App\Models\User;
use App\Services\ActivityLogger;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

it('records who did what, from where', function () {
    $user = User::factory()->create();
    $this->actingAs($user);
    request()->server->set('REMOTE_ADDR', '10.1.2.3');
    request()->headers->set('User-Agent', 'Test Phone');

    $log = app(ActivityLogger::class)->record(
        LogAction::Updated,
        $user,
        'log.user.updated',
        ['name' => $user->name],
        ['name' => 'Old'],
        ['name' => 'New'],
        'Wrong spelling',
    )->fresh();

    expect($log->user->is($user))->toBeTrue()
        ->and($log->action)->toBe(LogAction::Updated)
        ->and($log->subject->is($user))->toBeTrue()
        ->and($log->summary_key)->toBe('log.user.updated')
        ->and($log->summary_data)->toBe(['name' => $user->name])
        ->and($log->old_values)->toBe(['name' => 'Old'])
        ->and($log->new_values)->toBe(['name' => 'New'])
        ->and($log->reason)->toBe('Wrong spelling')
        ->and($log->ip_address)->toBe('10.1.2.3')
        ->and($log->user_agent)->toBe('Test Phone')
        ->and($log->created_at)->not->toBeNull();
});

it('never stores passwords or login tokens, even nested ones', function () {
    $secrets = ['name' => 'Karim', 'password' => 'secret-1', 'remember_token' => 'secret-2', 'extra' => ['password' => 'secret-3', 'note' => 'ok']];

    $log = app(ActivityLogger::class)->record(LogAction::Created, null, 'log.user.created', $secrets, $secrets, $secrets)->fresh();

    expect($log->old_values)->toEqual(['name' => 'Karim', 'extra' => ['note' => 'ok']])
        ->and($log->new_values)->toEqual(['name' => 'Karim', 'extra' => ['note' => 'ok']])
        ->and(json_encode($log->getAttributes()))->not->toContain('secret-');
});

it('refuses to change or remove a saved row', function (string $sql) {
    app(ActivityLogger::class)->record(LogAction::Login, null, 'log.auth.login');

    expect(fn () => DB::transaction(fn () => DB::statement($sql)))->toThrow(QueryException::class, 'append-only');
    expect(ActivityLog::count())->toBe(1);
})->with([
    'update' => "update activity_logs set reason = 'x'",
    'delete' => 'delete from activity_logs',
    'truncate' => 'truncate activity_logs',
]);

it('leaves no row when the action itself is rolled back', function () {
    try {
        DB::transaction(function () {
            app(ActivityLogger::class)->record(LogAction::Created, null, 'log.user.created');
            throw new RuntimeException('stop');
        });
    } catch (RuntimeException) {
    }

    expect(ActivityLog::count())->toBe(0);
});

it('refuses an action the enum does not know', function () {
    expect(fn () => DB::table('activity_logs')->insert(['action' => 'nonsense', 'summary_key' => 'x', 'created_at' => now()]))
        ->toThrow(QueryException::class, 'activity_logs_action_check');
});
