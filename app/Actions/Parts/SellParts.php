<?php

namespace App\Actions\Parts;

use App\Actions\Customers\RecordCustomerAdvance;
use App\Actions\People\ReadsBuyer;
use App\Actions\People\SaveCustomer;
use App\Enums\DiscountType;
use App\Enums\LogAction;
use App\Enums\OperationType;
use App\Enums\PaymentPurpose;
use App\Exceptions\BelowCostException;
use App\Exceptions\RequestAlreadySavedException;
use App\Exceptions\SamePhoneException;
use App\Models\ChargeType;
use App\Models\HeldCart;
use App\Models\Part;
use App\Models\PartSale;
use App\Models\ShopSetting;
use App\Services\ActivityLogger;
use App\Services\DayCloseService;
use App\Services\LedgerService;
use App\Services\OperationRunner;
use App\Services\PartReplay;
use App\Services\PostingService;
use App\Support\BanglaText;
use App\Support\BillTotals;
use App\Support\Choice;
use App\Support\Day;
use App\Support\DocumentNumber;
use App\Support\Money;
use App\Support\PaymentLines;
use App\Support\Quantity;
use App\Support\Typed;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

class SellParts
{
    use ReadsBuyer;

    private const MOST_ITEMS = 100;

    public function __construct(
        private OperationRunner $operations,
        private PostingService $posting,
        private LedgerService $ledger,
        private DayCloseService $days,
        private PartReplay $replay,
        private SaveCustomer $customers,
        private RecordCustomerAdvance $advances,
        private ActivityLogger $logger,
    ) {}

    /**
     * @param  array<string, mixed>  $data  date, customer_id or new_customer, items, discount_type, discount_value, charges, paid_now, advance_used, advance_kept, lines, note
     * @param  int|null  $heldCartId  the held cart that is sold. It is removed together with the sale, so it cannot be sold twice.
     *
     * @throws BelowCostException when the owner has not agreed yet to sell below cost
     * @throws SamePhoneException when another customer has the phone of the new one
     * @throws RequestAlreadySavedException
     */
    public function handle(string $requestId, array $data, bool $acceptBelowCost = false, bool $acceptSamePhone = false, ?int $heldCartId = null): PartSale
    {
        Gate::authorize('sell');

        try {
            return $this->operations->run($requestId, OperationType::PartSale, function () use ($data, $acceptBelowCost, $acceptSamePhone, $heldCartId): PartSale {
                if ($heldCartId !== null && HeldCart::query()->whereKey($heldCartId)->delete() === 0) {
                    throw ValidationException::withMessages(['item' => __('parts.held_cart_gone')]);
                }

                $clean = $this->validate($data);
                $this->refuseBelowCost($clean, $acceptBelowCost);

                if ($clean['new_customer'] !== null) {
                    $clean['customer_id'] = $this->customers->handle($clean['new_customer'], acceptSamePhone: $acceptSamePhone)->id;
                }

                $sale = new PartSale(['sale_no' => DocumentNumber::next(PartSale::class, 'sale_no', 'B'), 'created_by' => Auth::id()]);
                // A sale only brings money in, so no account can go below zero.
                $this->posting->apply($clean['date'], true, fn () => $this->write($sale, $clean));
                $values = $sale->logValues();
                $this->logger->record(LogAction::Created, $sale, $sale->isBelowCost() ? 'log.contract.below_cost' : 'log.document.created', $sale->logSummary(), [], $values);

                return $sale;
            }, $data)->subject;
        } catch (BelowCostException $exception) {
            // Outside the operation, so the refusal stays in the log.
            throw $this->answerBelowCost($exception);
        }
    }

    /**
     * Check a typed sale before asking for confirmation. The page asks the owner about a price below cost itself.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     *
     * @throws BelowCostException
     * @throws SamePhoneException
     */
    public function check(array $data, bool $acceptBelowCost = false, bool $acceptSamePhone = false): array
    {
        Gate::authorize('sell');
        $clean = $this->validate($data);

        try {
            $this->refuseBelowCost($clean, $acceptBelowCost);
        } catch (BelowCostException $exception) {
            throw $this->answerBelowCost($exception);
        }

        if ($clean['new_customer'] !== null && ! $acceptSamePhone) {
            $this->customers->askAboutSamePhone($clean['new_customer']['phone']);
        }

        return $clean;
    }

    /**
     * Save the sale with its products and money, then work out its cost and post it. Also used to correct one.
     *
     * @param  array<string, mixed>  $clean  from validate()
     */
    public function write(PartSale $sale, array $clean): void
    {
        $customerBefore = $sale->customer_id;
        $sale->fill(collect($clean)->except('items', 'charges', 'subtotal', 'lines', 'new_customer')->all())->save();
        $sale->unsetRelation('customer');
        $sale->setLines(PaymentPurpose::Payment, $clean['lines']);

        // A product taken off the bill goes back into stock.
        $before = $sale->items()->pluck('part_id');
        $sale->items()->delete();
        $sale->items()->createMany(array_map(fn (array $item): array => collect($item)->except('gross')->all(), $clean['items']));

        $sale->charges()->delete();
        $sale->charges()->createMany($clean['charges']);

        $this->replay->run($before->merge(array_column($clean['items'], 'part_id')), $sale);
        $this->ledger->sync($sale->load(PartSale::entryRelations()));
        $this->advances->refuseOverspent([$customerBefore, $sale->customer_id]);
    }

    /**
     * @param  array<string, mixed>  $data
     * @param  PartSale|null  $existing  the sale being corrected
     * @return array<string, mixed>
     *
     * @throws ValidationException
     */
    public function validate(array $data, ?PartSale $existing = null): array
    {
        [$clean, $errors] = $this->read($data, $existing);
        [$buyer, $buyerErrors] = $this->readBuyer($data, $existing === null, $existing?->customer_id);
        $errors += $buyerErrors;
        $hasBuyer = $buyer['customer_id'] !== null || is_array($data['new_customer'] ?? null);
        $isUnknownBuyer = ! $hasBuyer && Typed::text($data['customer_id'] ?? null) !== '';

        if ($errors === []) {
            $hasBaki = Money::compare(Money::add($clean['paid_now'], $clean['advance_used']), $clean['total']) < 0;
            $held = $this->heldFor($buyer['customer_id'], $existing);
            $keeps = ! Money::isZero($clean['advance_kept']);
            $errors = array_filter([
                'customer_id' => $isUnknownBuyer ? __('people.choose_customer') : ($hasBaki && ! $hasBuyer ? __('parts.baki_needs_customer') : null),
                'paid_now' => $hasBaki && $existing === null && ! ShopSetting::current()->parts_credit_allowed ? __('parts.no_baki_allowed') : null,
                'advance_used' => Money::compare($clean['advance_used'], $held) > 0 ? __('people.advance_only', ['amount' => Money::format($held)]) : null,
                'advance_kept' => match (true) {
                    ! $keeps => null,
                    ! $hasBuyer => __('parts.advance_needs_customer'),
                    $hasBaki || ! Money::isZero($clean['advance_used']) => __('parts.advance_kept_only_when_paid'),
                    default => null,
                },
            ]);
        }

        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }

        if ($existing === null) {
            $this->days->refuseIfClosed(Auth::user(), $clean['date']);
        }

        $used = $existing?->paymentLines->pluck('money_account_id')->all() ?? [];

        return [...$clean, ...$buyer, 'lines' => PaymentLines::parse($data['lines'] ?? null, Money::add($clean['paid_now'], $clean['advance_kept']), 'lines', $used)];
    }

    /**
     * The advance a bill of this customer may use. What the bill being corrected used itself is free again.
     */
    private function heldFor(?int $customerId, ?PartSale $existing): string
    {
        if ($customerId === null) {
            return '0.00';
        }

        $held = $this->ledger->customerAdvances([$customerId])[$customerId];
        $held = $existing?->customer_id === $customerId ? Money::add(Money::sub($held, $existing->advance_kept), $existing->advance_used) : $held;

        return Money::compare($held, '0') > 0 ? $held : '0.00';
    }

    /**
     * Work out the bill from what is typed. A row that cannot be read has a message and does not count in the sums.
     *
     * @param  array<string, mixed>  $data
     * @return array{array<string, mixed>, array<string, string>} values and messages
     */
    public function read(array $data, ?PartSale $existing = null): array
    {
        $date = Day::parse(Typed::text($data['date'] ?? null));
        $note = BanglaText::normalize(Typed::text($data['note'] ?? null)) ?: null;
        $typedPaid = Typed::text($data['paid_now'] ?? null);
        $paid = $typedPaid === '' ? '0.00' : Money::parseOrZero($typedPaid);
        [$used, $kept] = array_map(function (string $field) use ($data): ?string {
            $typed = Typed::text($data[$field] ?? null);

            return $typed === '' ? '0.00' : Money::parseOrZero($typed);
        }, ['advance_used', 'advance_kept']);
        [$items, $errors] = $this->items($data['items'] ?? null, $date, $existing);
        [$type, $value] = $this->discount($data);
        $bill = BillTotals::for($items, $type, $value ?? '0.00');
        [$charges, $chargeErrors] = $this->charges($data['charges'] ?? null, $existing);
        $total = Money::add($bill['total'], Money::sum(array_column($charges, 'amount')));

        $toPay = Money::sub($total, $used ?? '0');

        foreach ($bill['lines'] as $index => $line) {
            $items[$index] = [...$items[$index], ...$line];
            $errors += array_filter([
                "items.{$index}.discount_value" => $line['discount_amount'] === null ? __('cng.discount_too_much') : null,
                "items.{$index}.qty" => Money::isZero($line['gross']) ? __('parts.wrong_quantity') : null,
            ]);
        }

        return [[
            'date' => $date,
            'note' => $note,
            'items' => $items,
            'subtotal' => $bill['subtotal'],
            'discount_type' => $type,
            'discount_value' => $value,
            'discount_amount' => $bill['discount_amount'],
            'charges' => $charges,
            'total' => $total,
            'paid_now' => $paid,
            'advance_used' => $used,
            'advance_kept' => $kept,
        ], $errors + $chargeErrors + array_filter([
            'date' => Day::problem($date),
            'note' => mb_strlen((string) $note) > 300 ? __('money.note_too_long') : null,
            'discount_value' => match (true) {
                $value === null => __('money.wrong_amount'),
                $bill['discount_amount'] === null => __('cng.discount_too_much'),
                default => null,
            },
            'advance_used' => match (true) {
                $used === null => __('money.wrong_amount'),
                Money::compare($toPay, '0') < 0 => __('parts.paid_too_much', ['total' => Money::format($total)]),
                default => null,
            },
            'advance_kept' => $kept === null ? __('money.wrong_amount') : null,
            'paid_now' => match (true) {
                $paid === null => __('money.wrong_amount'),
                Money::compare($toPay, '0') >= 0 && Money::compare($paid, $toPay) > 0 => $toPay === $total
                    ? __('parts.paid_too_much', ['total' => Money::format($total)])
                    : __('parts.paid_too_much_after_advance', ['rest' => Money::format($toPay)]),
                default => null,
            },
        ])];
    }

    /**
     * Charges come on top, after every discount.
     *
     * @return array{list<array{charge_type_id: int, amount: string}>, array<string, string>} readable rows, and messages by field
     */
    private function charges(mixed $typed, ?PartSale $existing): array
    {
        $own = $existing?->charges->pluck('charge_type_id')->all() ?? [];
        $charges = $errors = [];

        foreach (is_array($typed) ? array_values(array_filter($typed, is_array(...))) : [] as $index => $row) {
            $typedId = Typed::text($row['charge_type_id'] ?? null);
            $id = Choice::active(ChargeType::query(), $typedId, in_array((int) $typedId, $own, true) ? (int) $typedId : null);
            $amount = Money::parse(Typed::text($row['amount'] ?? null));
            $problem = match (true) {
                $id === null => __('parts.choose_charge'),
                in_array($id, array_column($charges, 'charge_type_id'), true) => __('parts.charge_twice'),
                $amount === null => __('money.wrong_amount'),
                default => null,
            };

            if ($problem === null) {
                $charges[] = ['charge_type_id' => $id, 'amount' => $amount];
            } else {
                $errors["charges.{$index}.amount"] = $problem;
            }
        }

        return [$charges, $errors];
    }

    /**
     * @return array{array<int, array<string, mixed>>, array<string, string>} readable rows, and messages by field
     */
    private function items(mixed $typed, ?CarbonImmutable $date, ?PartSale $existing): array
    {
        $rows = is_array($typed) ? array_values(array_filter($typed, is_array(...))) : [];

        if ($rows === [] || count($rows) > self::MOST_ITEMS) {
            return [[], ['items' => __('parts.items_missing', ['most' => self::MOST_ITEMS])]];
        }

        $own = $existing?->items()->pluck('part_id')->all() ?? [];
        $items = $errors = $seen = [];

        foreach ($rows as $index => $row) {
            $typedId = Typed::text($row['part_id'] ?? null);
            $part = Part::query()->find(Choice::active(Part::query(), $typedId, in_array((int) $typedId, $own, true) ? (int) $typedId : null));
            $qty = Quantity::parse(Typed::text($row['qty'] ?? null));
            $price = Money::parse(Typed::text($row['unit_price'] ?? null));
            [$type, $value] = $this->discount($row);
            $problems = array_filter([
                'part_id' => match (true) {
                    $part === null => __('parts.choose_part'),
                    in_array($part->id, $seen, true) => __('parts.part_twice'),
                    default => null,
                },
                'qty' => match (true) {
                    $qty === null => __('parts.wrong_quantity'),
                    // For an earlier day or a correction the replay looks at the stock on every day.
                    $existing === null && $part !== null && $date?->isToday() && bccomp($qty, $part->qty_on_hand, 3) > 0 => __('parts.not_enough', ['left' => Quantity::format($part->qty_on_hand)]),
                    default => null,
                },
                'unit_price' => $price === null ? __('money.wrong_amount') : null,
                'discount_value' => $value === null ? __('money.wrong_amount') : null,
            ]);
            $seen[] = $part?->id;

            foreach ($problems as $field => $message) {
                $errors["items.{$index}.{$field}"] = $message;
            }

            if ($part !== null && $qty !== null && $price !== null && $value !== null) {
                $items[$index] = ['part_id' => $part->id, 'qty' => $qty, 'unit_price' => $price, 'discount_type' => $type, 'discount_value' => $value];
            }
        }

        return [$items, $errors];
    }

    /**
     * @param  array<string, mixed>  $row
     * @return array{?DiscountType, ?string} the value is null when it cannot be read
     */
    private function discount(array $row): array
    {
        $type = DiscountType::tryFrom(Typed::text($row['discount_type'] ?? null));
        $typed = Typed::text($row['discount_value'] ?? null);
        $value = $type === null || $typed === '' ? '0.00' : Money::parseOrZero($typed);

        return [$value !== null && Money::isZero($value) ? null : $type, $value];
    }

    /**
     * Every line is compared with its own cost on that day, after both discounts, so a good price on one cannot hide a bad one on another.
     *
     * @param  array<string, mixed>  $clean
     *
     * @throws BelowCostException
     */
    private function refuseBelowCost(array $clean, bool $accept): void
    {
        $short = $this->linesBelowCost($clean);

        if ($short !== [] && ! ($accept && Gate::allows('owner'))) {
            throw new BelowCostException(Money::sum($short), 'parts.below_cost_by',
                array_map(fn (array $item): array => ['part_id' => $item['part_id'], 'amount' => $item['line_total']], array_intersect_key($clean['items'], $short)));
        }
    }

    /**
     * How much each line is below its own cost. Only for the owner's eyes, because it gives away the cost.
     *
     * @param  array<string, mixed>  $clean  from validate() or read()
     * @return array<int, string> by row, only the rows that are too cheap
     */
    public function linesBelowCost(array $clean): array
    {
        $parts = Part::query()->findMany(array_column($clean['items'], 'part_id'))->keyBy('id');
        $short = array_map(fn (array $item): string => Money::sub(PartReplay::cost($item['qty'], ...$this->replay->stockOn($parts[$item['part_id']], $clean['date'])), $item['line_total']), $clean['items']);

        return array_filter($short, fn (string $amount): bool => Money::compare($amount, '0') > 0);
    }

    /**
     * The owner gets the question. A salesman is refused without learning the cost, and the try is logged.
     */
    private function answerBelowCost(BelowCostException $exception): BelowCostException|ValidationException
    {
        if (Gate::allows('owner')) {
            return $exception;
        }

        $errors = [];

        foreach ($exception->lines as $index => $line) {
            $part = Part::query()->findOrFail($line['part_id']);
            $this->logger->record(LogAction::AccessRefused, $part, 'log.part.refused_below_cost', ['name' => $part->fullName(), 'amount' => Money::format($line['amount'])]);
            $errors["items.{$index}.unit_price"] = __('parts.price_too_low');
        }

        return ValidationException::withMessages($errors);
    }
}
