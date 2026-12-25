<?php

namespace App\Livewire\Concerns;

use App\Actions\Parts\SellParts;
use App\Models\ChargeType;
use App\Models\Customer;
use App\Models\MoneyAccount;
use App\Models\Part;
use App\Services\LedgerService;
use App\Support\Money;
use App\Support\Quantity;
use App\Support\Typed;
use Illuminate\Support\Facades\Gate;

/**
 * The cart and the payment of a new sale. The customer may hand over more than the total and get change. Pair with HasPartSaleForm.
 */
trait TakesSalePayment
{
    /** Notes that are added to the cash with one tap. */
    private const NOTES = [20, 50, 100, 200, 500, 1000];

    public function receive(string $amount): void
    {
        $this->form['paid_now'] = $amount;
        $this->resetErrorBag('form.paid_now');
    }

    public function receiveMore(int $note): void
    {
        if (in_array($note, self::NOTES, true)) {
            $this->receive(Money::add($this->received($this->form) ?? '0.00', (string) $note));
        }
    }

    /**
     * Take as much off the bill as the customer left before.
     */
    public function useAdvance(): void
    {
        $total = app(SellParts::class)->read($this->form)[0]['total'];
        $held = $this->advanceOfCustomer();
        $this->form['advance_used'] = Money::compare($held, $total) > 0 ? $total : $held;
        $this->form['keep_change'] = false;
        $this->resetErrorBag(['form.advance_used', 'form.advance_kept', 'form.paid_now']);
    }

    public function removeAdvance(): void
    {
        $this->form['advance_used'] = '';
        $this->resetErrorBag(['form.advance_used', 'form.advance_kept', 'form.paid_now']);
    }

    public function changeQty(int $index, int $by): void
    {
        $items = $this->typedItems();

        if (! isset($items[$index])) {
            return;
        }

        $qty = bcadd(Quantity::parseOrZero(Typed::text($items[$index]['qty'] ?? null)) ?? '0', (string) ($by <=> 0), 3);

        if (bccomp($qty, '0', 3) > 0) {
            $items[$index]['qty'] = Quantity::format($qty);
            $this->form['items'] = $items;
        }
    }

    /**
     * Use one more money account. What was typed as received stays on the first one.
     */
    public function splitPayment(): void
    {
        $lines = $this->typedPayments();

        if (count($lines) === 1) {
            $this->form['lines'] = [[...$lines[0], 'amount' => Typed::text($this->payable($this->form)['paid_now'] ?? null)]];
        }

        $this->addLine('lines');
    }

    /**
     * Put on one account what the others leave of the total.
     */
    public function fillRest(int $index): void
    {
        $lines = $this->typedPayments();

        if (isset($lines[$index])) {
            $others = $this->sumOf(array_diff_key($lines, [$index => true]));
            $rest = Money::sub($this->toCollect(app(SellParts::class)->read($this->form)[0]), $others);
            $lines[$index]['amount'] = str_starts_with($rest, '-') ? '0.00' : $rest;
            $this->form['lines'] = $lines;
            $this->resetErrorBag(['form.paid_now', 'form.lines']);
        }
    }

    public function removePayment(int $index): void
    {
        $lines = $this->typedPayments();
        unset($lines[$index]);

        if (count($lines) === 1) {
            $this->form['paid_now'] = Typed::text(array_first($lines)['amount'] ?? null);
        }

        $this->removeLine('lines', $index);
        $this->resetErrorBag(['form.paid_now', 'form.lines']);
    }

    /**
     * The sale as it is saved: money received above the total is change, so only the total counts as paid.
     * Over several accounts the parts are what was paid, and there is no change.
     * What is more than the total can also stay with the shop as an advance.
     *
     * @param  array<string, mixed>  $form
     * @return array<string, mixed>
     */
    private function payable(array $form): array
    {
        $lines = $this->typedPayments($form);
        $isSplit = count($lines) > 1;
        $form = [...$form, 'advance_kept' => '', ...($isSplit ? ['paid_now' => $this->sumOf($lines)] : [])];
        [$bill] = app(SellParts::class)->read($form);
        $toCollect = $this->toCollect($bill);
        $keeps = ($form['keep_change'] ?? false) === true;

        if ($bill['paid_now'] === null || Money::compare($bill['paid_now'], $toCollect) <= 0 || ($isSplit && ! $keeps)) {
            return $form;
        }

        return [...$form, 'paid_now' => $toCollect, 'advance_kept' => $keeps ? Money::sub($bill['paid_now'], $toCollect) : ''];
    }

    /**
     * What the customer handed over. Null when it cannot be read.
     *
     * @param  array<string, mixed>  $form
     */
    private function received(array $form): ?string
    {
        $lines = $this->typedPayments($form);
        $typed = Typed::text($form['paid_now'] ?? null);

        return count($lines) > 1 ? $this->sumOf($lines) : ($typed === '' ? '0.00' : Money::parseOrZero($typed));
    }

    /**
     * The total, and the round amounts above it that a customer is likely to hand over.
     *
     * @return list<string>
     */
    private function quickCash(string $total): array
    {
        if (Money::compare($total, '0') <= 0) {
            return [];
        }

        $rounded = array_map(function (string $step) use ($total): string {
            $times = bcdiv($total, $step, 0);

            return bcmul(bccomp(bcmul($times, $step, 2), $total, 2) < 0 ? bcadd($times, '1') : $times, $step, 2);
        }, ['100', '500', '1000']);

        return array_values(array_unique([Money::add($total, '0'), ...$rounded]));
    }

    /**
     * @return array<string, mixed>
     */
    private function paymentOptions(): array
    {
        $options = $this->partSaleOptions(form: $this->payable($this->form));
        $received = $this->received($this->form);
        $more = $received === null ? '0.00' : Money::sub($received, $this->toCollect($options['bill']));
        $isMore = Money::compare($more, '0') > 0;
        $isSplit = count($this->typedPayments()) > 1;
        $keeps = ($this->form['keep_change'] ?? false) === true;

        return [
            ...$options,
            'extra' => $isMore ? $more : '0.00',
            'due' => $received === null ? null : ($isMore ? '0.00' : Money::negate($more)),
            'change' => $isMore && ! $isSplit && ! $keeps ? $more : '0.00',
            'quickCash' => $this->quickCash($this->toCollect($options['bill'])),
            'notes' => self::NOTES,
            'over' => $isMore && $isSplit && ! $keeps ? $more : '0.00',
            'belowCost' => Gate::allows('owner') ? app(SellParts::class)->linesBelowCost($options['bill']) : [],
            'customerDue' => $options['customer'] instanceof Customer ? app(LedgerService::class)->customerBalance($options['customer']) : null,
        ];
    }

    /**
     * Everything about the sale, from the same figures that are saved.
     *
     * @param  array<string, mixed>  $sale  from SellParts::check()
     * @param  array<string, mixed>  $form  as typed
     * @param  list<string>  $warnings
     * @return array{title: string, warnings: list<string>, facts: list<array{label: string, value: string}>, items: list<array{name: string, detail: string, discount: ?string, total: string}>, sums: list<array{label: string, value: string, tone: string}>, confirm: string}
     */
    private function reviewOf(array $sale, array $form, array $warnings): array
    {
        $parts = Part::query()->with(['brand', 'unit'])->findMany(array_column($sale['items'], 'part_id'))->keyBy('id');
        $customer = Customer::query()->find($sale['customer_id']);
        $accounts = MoneyAccount::query()->findMany(array_column($sale['lines'], 'money_account_id'))->pluck('name', 'id');
        $chargeNames = ChargeType::query()->pluck('name', 'id');
        $due = Money::sub(Money::sub($sale['total'], $sale['advance_used']), $sale['paid_now']);
        $change = count($sale['lines']) > 1 ? '0.00' : Money::sub($this->received($form) ?? '0.00', Money::add($sale['paid_now'], $sale['advance_kept']));
        $dueAfter = $customer === null ? $due : Money::add(app(LedgerService::class)->customerBalance($customer), $due);
        $sum = fn (string $label, string $amount, string $tone = ''): array => ['label' => $label, 'value' => ($tone === 'less' ? '−' : '').Money::format($amount), 'tone' => $tone];

        $received = array_map(fn (array $line): array => $sum(
            __('parts.received').': '.$accounts[$line['money_account_id']].(isset($line['note']) ? " ({$line['note']})" : ''), Money::add($line['amount'], $change),
        ), $sale['lines']);

        return [
            'title' => __('parts.check_sale'),
            'warnings' => $warnings,
            'facts' => array_values(array_filter([
                ['label' => __('money.date'), 'value' => $sale['date']->format('d/m/Y')],
                ['label' => __('parts.customer'), 'value' => $sale['new_customer']['name'] ?? $customer?->name ?? __('parts.walk_in')],
                $sale['note'] === null ? null : ['label' => __('money.note'), 'value' => $sale['note']],
            ])),
            'items' => array_map(fn (array $item): array => [
                'name' => $parts[$item['part_id']]->fullName(),
                'detail' => Quantity::format($item['qty']).' '.$parts[$item['part_id']]->unit->name.' × '.Money::format($item['unit_price']),
                'discount' => Money::isZero($item['discount_amount']) ? null : '−'.Money::format($item['discount_amount']),
                'total' => Money::format(Money::add($item['line_total'], $item['bill_discount_share'])),
            ], array_values($sale['items'])),
            'sums' => [
                ...(Money::isZero($sale['discount_amount']) && $sale['charges'] === [] ? [] : [$sum(__('parts.subtotal'), $sale['subtotal'])]),
                ...(Money::isZero($sale['discount_amount']) ? [] : [$sum(__('parts.bill_discount'), $sale['discount_amount'], 'less')]),
                ...array_map(fn (array $charge): array => $sum($chargeNames[$charge['charge_type_id']], $charge['amount']), $sale['charges']),
                $sum(__('parts.total'), $sale['total'], 'total'),
                ...(Money::isZero($sale['advance_used']) ? [] : [$sum(__('parts.from_advance'), $sale['advance_used'], 'less')]),
                ...($received === [] ? [$sum(__('parts.received'), '0')] : $received),
                ...(Money::isZero($sale['advance_kept']) ? [] : [$sum(__('parts.kept_as_advance'), $sale['advance_kept'], 'change')]),
                ...(Money::isZero($change) ? [] : [$sum(__('parts.give_back_change'), $change, 'change')]),
                ...(Money::isZero($due) ? [] : [$sum(__('parts.due'), $due, 'due')]),
                ...($customer === null || Money::compare($dueAfter, '0') <= 0 ? [] : [$sum(__('parts.due_after'), $dueAfter)]),
            ],
            'confirm' => __('parts.confirm_sale_button'),
        ];
    }

    /**
     * @param  array<string, mixed>|null  $form
     * @return list<array<string, mixed>>
     */
    private function typedPayments(?array $form = null): array
    {
        return array_values(array_filter((array) (($form ?? $this->form)['lines'] ?? []), is_array(...)));
    }

    /**
     * @param  array<int, array<string, mixed>>  $lines
     */
    private function sumOf(array $lines): string
    {
        return Money::sum(array_map(fn (array $line): string => Money::parseOrZero(Typed::text($line['amount'] ?? null)) ?? '0.00', $lines));
    }
}
