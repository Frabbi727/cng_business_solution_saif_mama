<?php

namespace App\Actions\Parts;

use App\Enums\LogAction;
use App\Models\HeldCart;
use App\Services\ActivityLogger;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

class DiscardHeldCart
{
    public function __construct(private ActivityLogger $logger) {}

    /**
     * Someone else may have sold or discarded it already. Then there is nothing to do.
     */
    public function handle(int $id): void
    {
        Gate::authorize('sell');

        DB::transaction(function () use ($id): void {
            $cart = HeldCart::query()->lockForUpdate()->find($id);

            if ($cart !== null) {
                $cart->delete();
                $this->logger->record(LogAction::Deleted, $cart, 'log.held_cart.discarded', $cart->logSummary());
            }
        });
    }
}
