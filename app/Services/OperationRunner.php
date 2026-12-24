<?php

namespace App\Services;

use App\Enums\OperationType;
use App\Models\Operation;
use Closure;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use LogicException;

/**
 * Runs one tap on Save: once only, one at a time in the whole shop, and completely or not at all.
 */
class OperationRunner
{
    private const LOCK_KEY = 20261225;

    private ?Operation $current = null;

    /**
     * Do the work, or return the first result when this request was already done.
     *
     * @param  Closure(): (Model|null|mixed)  $work  A returned model becomes the operation's subject.
     */
    public function run(string $requestId, OperationType $type, Closure $work): Operation
    {
        if ($this->current !== null) {
            throw new LogicException('An operation is already running.');
        }

        try {
            return DB::transaction(function () use ($requestId, $type, $work): Operation {
                self::lock();
                $done = Operation::query()->where('request_id', $requestId)->first();

                if ($done !== null) {
                    if ($done->type !== $type || $done->user_id !== Auth::id()) {
                        throw new LogicException('This request id was used for something else.');
                    }

                    return $done;
                }

                $this->current = Operation::query()->create(['request_id' => $requestId, 'type' => $type, 'user_id' => Auth::id()]);
                $result = $work();

                if ($result instanceof Model) {
                    $this->current->subject()->associate($result)->save();
                }

                return $this->current;
            });
        } finally {
            $this->current = null;
        }
    }

    public function current(): ?Operation
    {
        return $this->current;
    }

    /**
     * Wait for any other money or stock change to finish. Held until the transaction ends.
     */
    public static function lock(): void
    {
        DB::select('select pg_advisory_xact_lock(?)', [self::LOCK_KEY]);
    }
}
