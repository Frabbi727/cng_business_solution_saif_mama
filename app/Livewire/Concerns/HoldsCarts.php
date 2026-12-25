<?php

namespace App\Livewire\Concerns;

use App\Actions\Parts\DiscardHeldCart;
use App\Actions\Parts\HoldCart;
use App\Models\Customer;
use App\Models\HeldCart;
use App\Models\MoneyAccount;
use App\Models\Operation;
use App\Models\Part;
use App\Services\ProductHistory;
use App\Support\CartForm;
use App\Support\Choice;
use App\Support\Money;
use App\Support\Typed;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;

/**
 * Puts a cart aside and takes it back, and takes back the unsaved cart that the browser kept. Pair with TakesSalePayment.
 */
trait HoldsCarts
{
    public string $holdName = '';

    /** The held cart that is in the cart now. Its sale removes it. */
    #[Locked]
    public ?int $heldCartId = null;

    /** What changed in a cart that was taken back. */
    #[Locked]
    public string $cartNotice = '';

    /**
     * Products whose selling price changed while the cart was held.
     *
     * @var array<int, array{name: string, old: string, new: string}> by product id
     */
    #[Locked]
    public array $newPrices = [];

    public function hold(): void
    {
        $this->resetErrorBag('holdName');

        try {
            app(HoldCart::class)->handle($this->form, $this->holdName, $this->heldCartId);
        } catch (ValidationException $exception) {
            $this->addError('holdName', $exception->getMessage());

            return;
        }

        $this->startRequest();
        $this->emptyCart();
        $this->dispatch('cart-held');
        $this->notify(__('parts.cart_is_held'));
    }

    public function resume(int $id): void
    {
        if ($this->typedItems() === []) {
            $this->takeBack($id);
        } else {
            $this->askToConfirm(__('parts.confirm_replace_cart'), 'takeBack', [$id]);
        }
    }

    protected function takeBack(int $id): void
    {
        $this->loadCart(HeldCart::query()->find($id)->form ?? [], $id);
    }

    public function askToDiscard(int $id): void
    {
        $cart = HeldCart::query()->find($id);

        if ($cart !== null) {
            $this->askToConfirm(__('parts.confirm_discard_cart', $cart->logSummary()), 'discard', [$id]);
        }
    }

    protected function discard(int $id): void
    {
        app(DiscardHeldCart::class)->handle($id);

        if ($this->heldCartId === $id) {
            $this->heldCartId = null;
        }
    }

    /**
     * Fill the cart again. What was agreed stays, and what is not there any more is taken out and named.
     *
     * @param  array<mixed>  $form  from a held cart or from the browser
     * @param  string  $requestId  of an unsaved cart from the browser. The sale may have been saved when its answer got lost.
     */
    public function loadCart(array $form, ?int $heldCartId = null, string $requestId = ''): void
    {
        $held = $heldCartId === null ? null : HeldCart::query()->find($heldCartId);
        $isSaved = Str::isUuid($requestId) && Operation::query()->where('request_id', $requestId)->exists();
        $clean = CartForm::clean($form);

        if ($isSaved || $clean['items'] === [] || ($heldCartId !== null && $held === null)) {
            $this->dispatch('draft-gone');

            if ($heldCartId !== null && ! $isSaved) {
                $this->addError('item', __('parts.held_cart_gone'));
            }

            return;
        }

        $this->startRequest();
        $this->emptyCart();
        $this->requestId = Str::isUuid($requestId) ? $requestId : $this->requestId;
        $this->heldCartId = $held?->id;
        $this->holdName = (string) $held?->name;
        $this->form = [...$this->form, ...$clean, ...$this->paymentsStillThere($clean)];
        $this->form['customer_id'] = (string) Choice::active(Customer::query(), $clean['customer_id']);

        $ids = array_column($clean['items'], 'part_id');
        $offered = Part::query()->offered()->whereKey($ids)->pluck('id')->all();
        $this->form['items'] = array_values(array_filter($clean['items'], fn (array $item): bool => in_array((int) $item['part_id'], $offered, true)));
        $gone = Part::query()->with(['brand'])->whereKey(array_diff($ids, $offered))->get();
        $this->cartNotice = $gone->isEmpty() ? '' : __('parts.taken_out', ['names' => $gone->map(fn (Part $part): string => $part->fullName())->join(', ')]);
        $this->newPrices = $held === null ? [] : $this->pricesChangedSince($held);
    }

    /**
     * Give the products whose selling price changed their present one. A discount that was agreed stays.
     */
    public function takeNewPrices(): void
    {
        $parts = Part::query()->findMany(array_keys($this->newPrices))->keyBy('id');

        foreach ($this->typedItems() as $index => $item) {
            $part = $parts[(int) Typed::text($item['part_id'] ?? null)] ?? null;

            if ($part !== null) {
                $this->form['items'][$index]['unit_price'] = $this->newItem($part)['unit_price'];
            }
        }

        $this->newPrices = [];
    }

    /**
     * @return array<int, array{name: string, old: string, new: string}>
     */
    private function pricesChangedSince(HeldCart $held): array
    {
        $typed = array_column($this->form['items'], 'unit_price', 'part_id');
        $changes = [];

        foreach (Part::query()->with('brand')->findMany(array_keys($typed)) as $part) {
            $old = app(ProductHistory::class)->priceBefore($part, $held->updated_at);

            if ($old !== null && Money::compare($old, $part->sale_price) !== 0 && Money::parse($typed[$part->id]) !== $part->sale_price) {
                $changes[$part->id] = ['name' => $part->fullName(), 'old' => Money::format($old), 'new' => Money::format($part->sale_price)];
            }
        }

        return $changes;
    }

    /**
     * @param  array{lines: list<array<string, string>>, paid_now: string}  $clean
     * @return array{lines: list<array<string, string>>, paid_now: string}
     */
    private function paymentsStillThere(array $clean): array
    {
        $accounts = MoneyAccount::active()->pluck('id')->all();
        $lines = array_values(array_filter($clean['lines'], fn (array $line): bool => in_array((int) $line['money_account_id'], $accounts, true)));

        return [
            'lines' => $lines === [] ? $this->firstLine() : $lines,
            'paid_now' => count($clean['lines']) > 1 && count($lines) < 2 ? ($lines[0]['amount'] ?? '') : $clean['paid_now'],
        ];
    }
}
