<?php

use App\Enums\LogAction;
use App\Enums\OperationType;
use App\Models\ActivityLog;
use App\Models\Operation;
use App\Models\User;
use App\Services\ActivityLogger;
use App\Services\OperationRunner;
use Illuminate\Support\Str;

beforeEach(fn () => $this->actingAs($this->owner = User::factory()->owner()->create()));

it('does the work once for one tap and returns the first result', function () {
    $id = (string) Str::uuid();
    $times = 0;
    $work = function () use (&$times) {
        $times++;

        return $this->owner;
    };

    $first = app(OperationRunner::class)->run($id, OperationType::MoneyEntry, $work);
    $second = app(OperationRunner::class)->run($id, OperationType::MoneyEntry, $work);

    expect($times)->toBe(1)->and($second->is($first))->toBeTrue()->and($second->subject->is($this->owner))->toBeTrue();
});

it('refuses to reuse one tap for another kind of work', function () {
    $id = (string) Str::uuid();
    app(OperationRunner::class)->run($id, OperationType::MoneyEntry, fn () => null);

    expect(fn () => app(OperationRunner::class)->run($id, OperationType::DayClose, fn () => null))->toThrow(LogicException::class);
});

it('leaves nothing behind when the work fails, and can run again', function () {
    $id = (string) Str::uuid();

    expect(fn () => app(OperationRunner::class)->run($id, OperationType::MoneyEntry, function () {
        app(ActivityLogger::class)->record(LogAction::Created, null, 'log.user.created', ['name' => 'x']);
        throw new RuntimeException('stop');
    }))->toThrow(RuntimeException::class);

    expect(Operation::count())->toBe(0)->and(ActivityLog::count())->toBe(0)
        ->and(app(OperationRunner::class)->current())->toBeNull()
        ->and(app(OperationRunner::class)->run($id, OperationType::MoneyEntry, fn () => null)->exists)->toBeTrue();
});

it('marks log rows with the operation they belong to', function () {
    $operation = app(OperationRunner::class)->run((string) Str::uuid(), OperationType::MoneyEntry, function () {
        app(ActivityLogger::class)->record(LogAction::Created, null, 'log.user.created', ['name' => 'inside']);
    });
    app(ActivityLogger::class)->record(LogAction::Created, null, 'log.user.created', ['name' => 'outside']);

    expect(ActivityLog::orderBy('id')->pluck('operation_id')->all())->toBe([$operation->id, null]);
});
