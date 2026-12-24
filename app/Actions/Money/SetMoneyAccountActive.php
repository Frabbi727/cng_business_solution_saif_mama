<?php

namespace App\Actions\Money;

use App\Enums\LogAction;
use App\Models\MoneyAccount;
use App\Services\ActivityLogger;
use App\Services\OperationRunner;
use App\Support\Money;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

class SetMoneyAccountActive
{
    public function __construct(private ActivityLogger $logger) {}

    /**
     * Switch a money account on, or off when it is empty.
     */
    public function handle(int $id, bool $active): void
    {
        Gate::authorize('owner');

        DB::transaction(function () use ($id, $active): void {
            // Nobody can put money in between the balance check and the switch.
            OperationRunner::lock();
            $account = MoneyAccount::query()->findOrFail($id);

            if ($account->is_active === $active) {
                return;
            }

            if (! $active) {
                $this->refuseIfNeeded($account);
            }

            $account->update(['is_active' => $active]);
            $this->logger->record(
                LogAction::Updated,
                $account,
                $active ? 'log.money_account.switched_on' : 'log.money_account.switched_off',
                ['name' => $account->name],
                ['is_active' => ! $active],
                ['is_active' => $active],
            );
        });
    }

    private function refuseIfNeeded(MoneyAccount $account): void
    {
        $problem = match (true) {
            ! Money::isZero($account->balance()) => __('money.account_not_empty', ['balance' => Money::format($account->balance())]),
            MoneyAccount::active()->whereKeyNot($account->id)->doesntExist() => __('money.last_account'),
            default => null,
        };

        if ($problem !== null) {
            throw ValidationException::withMessages(['item' => $problem]);
        }
    }
}
