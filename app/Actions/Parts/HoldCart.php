<?php

namespace App\Actions\Parts;

use App\Enums\LogAction;
use App\Models\HeldCart;
use App\Services\ActivityLogger;
use App\Support\BanglaText;
use App\Support\CartForm;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Puts a cart aside. Nothing is posted and no stock is kept for it.
 */
class HoldCart
{
    private const LONGEST_NAME = 60;

    public function __construct(private SellParts $sales, private ActivityLogger $logger) {}

    /**
     * @param  array<string, mixed>  $form  the sale as typed
     * @param  int|null  $id  the held cart this one came from, which is replaced
     *
     * @throws ValidationException
     */
    public function handle(array $form, ?string $name, ?int $id = null): HeldCart
    {
        Gate::authorize('sell');
        $clean = CartForm::clean($form);
        $name = Str::squish(BanglaText::normalize((string) $name)) ?: null;

        if ($clean['items'] === [] || mb_strlen((string) $name) > self::LONGEST_NAME) {
            throw ValidationException::withMessages(['name' => $clean['items'] === [] ? __('parts.cart_empty') : __('parts.hold_name_too_long', ['most' => self::LONGEST_NAME])]);
        }

        return DB::transaction(function () use ($clean, $name, $id): HeldCart {
            $cart = $id === null ? new HeldCart : HeldCart::query()->lockForUpdate()->find($id);

            if ($cart === null) {
                throw ValidationException::withMessages(['name' => __('parts.held_cart_gone')]);
            }

            $cart->fill([
                'name' => $name, 'form' => $clean, 'created_by' => Auth::id(),
                'total' => $this->sales->read([...$clean, 'date' => today()->toDateString()])[0]['total'],
            ])->save();
            $this->logger->record($id === null ? LogAction::Created : LogAction::Updated, $cart, 'log.held_cart.held', $cart->logSummary());

            return $cart;
        });
    }
}
