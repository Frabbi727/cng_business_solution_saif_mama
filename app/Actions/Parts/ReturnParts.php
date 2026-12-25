<?php

namespace App\Actions\Parts;

use App\Enums\LogAction;
use App\Enums\OperationType;
use App\Enums\PaymentPurpose;
use App\Exceptions\BelowZeroException;
use App\Exceptions\RequestAlreadySavedException;
use App\Models\Part;
use App\Models\PartReturn;
use App\Models\PartReturnItem;
use App\Models\PartSale;
use App\Services\ActivityLogger;
use App\Services\LedgerService;
use App\Services\OperationRunner;
use App\Services\PartReplay;
use App\Services\PartSaleCalculator;
use App\Services\PostingService;
use App\Support\BanglaText;
use App\Support\Choice;
use App\Support\Day;
use App\Support\Money;
use App\Support\PaymentLines;
use App\Support\Quantity;
use App\Support\Typed;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

/**
 * Takes parts back. Their value lowers the baki of the bill first, and the rest is given back in money.
 */
class ReturnParts
{
    public function __construct(
        private OperationRunner $operations,
        private PostingService $posting,
        private LedgerService $ledger,
        private PartReplay $replay,
        private PartSaleCalculator $calculator,
        private ActivityLogger $logger,
    ) {}

    /**
     * @param  array<string, mixed>  $data  date, part_sale_id (empty when sold before the app), items, lines, note
     *
     * @throws BelowZeroException
     * @throws RequestAlreadySavedException
     */
    public function handle(string $requestId, array $data, bool $acceptBelowZero = false): PartReturn
    {
        Gate::authorize('owner');

        return $this->operations->run($requestId, OperationType::PartReturn, function () use ($data, $acceptBelowZero): PartReturn {
            $clean = $this->validate($data);
            $return = new PartReturn(['part_sale_id' => $clean['part_sale_id'], 'created_by' => Auth::id()]);
            $this->posting->apply($clean['date'], $acceptBelowZero, fn () => $this->write($return, $clean));
            $this->logger->record(LogAction::Created, $return, 'log.document.created', $return->logSummary(), [], $return->logValues(), $return->note);

            return $return;
        }, $data)->subject;
    }

    /**
     * Save it with its products and refund, then bring stock, costs and entries up to date. Also used to correct one.
     *
     * @param  array<string, mixed>  $clean  from validate()
     */
    public function write(PartReturn $return, array $clean): void
    {
        $return->fill(collect($clean)->except('items', 'lines')->all())->save();
        $return->setLines(PaymentPurpose::Refund, $clean['lines']);

        $before = $return->items()->pluck('part_id');
        $return->items()->delete();
        $return->items()->createMany($clean['items']);

        $this->replay->run($before->merge(array_column($clean['items'], 'part_id')), $return);
        $this->ledger->sync($return->load(PartReturn::entryRelations()));

        if ($return->partSale !== null) {
            $this->calculator->refuseOverpaid($return->partSale);
        }
    }

    /**
     * @param  array<string, mixed>  $data
     * @param  PartReturn|null  $existing  the return being corrected. It stays on its own bill.
     * @return array<string, mixed>
     *
     * @throws ValidationException
     */
    public function validate(array $data, ?PartReturn $existing = null): array
    {
        $typedSale = Typed::text($data['part_sale_id'] ?? null);
        $sale = $existing === null ? (ctype_digit($typedSale) && strlen($typedSale) < 19 ? PartSale::query()->standing()->find((int) $typedSale) : null) : $existing->partSale;

        if ($existing === null && $sale === null && $typedSale !== '') {
            throw ValidationException::withMessages(['item' => __('parts.choose_sale')]);
        }

        $date = Day::parse(Typed::text($data['date'] ?? null));
        $note = BanglaText::normalize(Typed::text($data['note'] ?? null)) ?: null;
        [$items, $errors] = $this->items($data['items'] ?? null, $sale, $existing);
        $value = Money::sum(array_column($items, 'value'));
        ['refund' => $refund, 'most' => $most] = $this->outcome($sale, $value, $existing);
        $errors += array_filter([
            'date' => Day::problem($date) ?? ($sale !== null && $date->lessThan($sale->date) ? __('cng.before_sale') : null),
            'note' => mb_strlen((string) $note) > 300 ? __('money.note_too_long') : null,
            'items' => $most !== null && Money::compare($value, $most) > 0 ? __('parts.return_too_dear', ['most' => Money::format($most)]) : null,
        ]);

        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }

        $used = $existing?->paymentLines->pluck('money_account_id')->all() ?? [];

        return [
            'part_sale_id' => $sale?->id, 'date' => $date, 'note' => $note, 'value' => $value, 'refund' => $refund, 'items' => $items,
            'lines' => PaymentLines::parse($data['lines'] ?? null, $refund, 'lines', $used),
        ];
    }

    /**
     * How much of a value is given back in money, and the highest value there can be. Null when there is no limit.
     *
     * @return array{refund: string, most: ?string}
     */
    public function outcome(?PartSale $sale, string $value, ?PartReturn $existing = null): array
    {
        if ($sale === null) {
            return ['refund' => $value, 'most' => null];
        }

        $sums = $this->calculator->sums([$sale->id])[$sale->id];
        $due = Money::sub(Money::add($sums['due'], $existing->value ?? '0'), $existing->refund ?? '0');
        $notGivenBack = Money::add(Money::sub($sums['paid'], $sums['refunded']), $existing->refund ?? '0');
        $rest = Money::sub($value, $due);

        return ['refund' => Money::compare($rest, '0') > 0 ? $rest : '0.00', 'most' => Money::add($due, $notGivenBack)];
    }

    /**
     * How much of each product of a bill has already come back.
     *
     * @return array<int, string> by part id
     */
    public function returnedQty(PartSale $sale, ?PartReturn $except = null): array
    {
        return PartReturnItem::query()->whereHas('return', fn ($return) => $return->standing()->where('part_sale_id', $sale->id)->whereKeyNot($except?->id ?? 0))
            ->groupBy('part_id')->selectRaw('part_id, sum(qty)::text as qty')->pluck('qty', 'part_id')->all();
    }

    /**
     * What a quantity was sold for after every discount. Without a bill, today's price.
     */
    public function suggestedValue(?PartSale $sale, int $partId, string $qty, ?PartReturn $existing = null): ?string
    {
        if ($sale === null) {
            $price = Part::query()->whereKey($partId)->value('sale_price');

            return $price === null ? null : bcround(bcmul($price, $qty, 5), 2);
        }

        $line = $sale->items->firstWhere('part_id', $partId);
        $before = $this->returnedQty($sale, $existing)[$partId] ?? '0';

        return $line === null || bccomp(bcadd($before, $qty, 3), $line->qty, 3) > 0 ? null : PartReplay::portion($line->line_total, $before, $qty, $line->qty);
    }

    /**
     * A row without a quantity was not returned.
     *
     * @return array{list<array{part_id: int, qty: string, value: string, back_to_stock: bool}>, array<string, string>} rows and messages by field
     */
    private function items(mixed $typed, ?PartSale $sale, ?PartReturn $existing): array
    {
        $rows = array_filter(is_array($typed) ? array_values($typed) : [], fn (mixed $row): bool => is_array($row) && ! in_array(Typed::text($row['qty'] ?? null), ['', '0'], true));

        if ($rows === [] || count($rows) > 100) {
            return [[], ['items' => __('parts.nothing_returned')]];
        }

        $sold = $sale?->items->keyBy('part_id');
        $returned = $sale === null ? [] : $this->returnedQty($sale, $existing);
        $own = $existing?->items->pluck('part_id')->all() ?? [];
        $items = $errors = [];

        foreach ($rows as $index => $row) {
            $typedId = (int) Typed::text($row['part_id'] ?? null);
            $isKnown = $sold === null ? Choice::active(Part::query(), (string) $typedId, in_array($typedId, $own, true) ? $typedId : null) !== null : $sold->has($typedId);
            $qty = Quantity::parse(Typed::text($row['qty'] ?? null));
            $value = Money::parseOrZero(Typed::text($row['value'] ?? null));
            $left = $sold !== null && $isKnown ? bcsub($sold[$typedId]->qty, $returned[$typedId] ?? '0', 3) : null;
            $problems = array_filter([
                'part_id' => match (true) {
                    ! $isKnown => __('parts.choose_part'),
                    in_array($typedId, array_column($items, 'part_id'), true) => __('parts.part_twice'),
                    default => null,
                },
                'qty' => match (true) {
                    $qty === null => __('parts.wrong_quantity'),
                    $left !== null && bccomp($qty, $left, 3) > 0 => __('parts.can_return', ['left' => Quantity::format($left)]),
                    default => null,
                },
                'value' => $value === null ? __('money.wrong_amount') : null,
            ]);

            foreach ($problems as $field => $message) {
                $errors["items.{$index}.{$field}"] = $message;
            }

            if ($problems === []) {
                $items[] = ['part_id' => $typedId, 'qty' => $qty, 'value' => $value, 'back_to_stock' => Typed::text($row['back_to_stock'] ?? null) === '1'];
            }
        }

        return [$items, $errors];
    }
}
