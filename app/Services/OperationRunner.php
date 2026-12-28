<?php

namespace App\Services;

use App\Enums\OperationType;
use App\Exceptions\RequestAlreadySavedException;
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
     * @param  array<string, mixed>  $input  What the user typed, to notice when a request comes back with other values.
     *
     * @throws RequestAlreadySavedException
     */
    public function run(string $requestId, OperationType $type, Closure $work, array $input = []): Operation
    {
        if ($this->current !== null) {
            throw new LogicException('An operation is already running.');
        }

        try {
            return DB::transaction(function () use ($requestId, $type, $work, $input): Operation {
                self::lock();
                ksort($input);
                $hash = $input === [] ? null : hash('sha256', json_encode($input));
                $done = Operation::query()->where('request_id', $requestId)->first();

                if ($done !== null) {
                    if ($done->type !== $type || $done->user_id !== Auth::id()) {
                        throw new LogicException('This request id was used for something else.');
                    }

                    if ($done->input_hash !== $hash) {
                        throw new RequestAlreadySavedException($done);
                    }

                    return $done;
                }

                $this->current = Operation::query()->create(['request_id' => $requestId, 'type' => $type, 'user_id' => Auth::id(), 'input_hash' => $hash]);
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

    /**
     * Do work that needs an operation, let the caller look at the result, and undo everything.
     *
     * It borrows the latest operation, so it also works at night when nobody is logged in.
     *
     * @param  Closure(): void  $work
     */
    public function pretend(Closure $work): void
    {
        if ($this->current !== null) {
            throw new LogicException('An operation is already running.');
        }

        DB::beginTransaction();

        try {
            $this->current = Operation::query()->latest('id')->first();

            if ($this->current !== null) {
                $work();
            }
        } finally {
            $this->current = null;
            DB::rollBack();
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

    /**
     * Wait for any change that is being saved, and keep new ones waiting until this connection is closed.
     */
    public static function holdShop(): void
    {
        DB::statement("set lock_timeout = '15s'");
        DB::select('select pg_advisory_lock(?)', [self::LOCK_KEY]);
    }
}
